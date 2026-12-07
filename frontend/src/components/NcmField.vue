<template>
  <section class="p-4 border-b border-border" aria-label="Classificação fiscal (NCM)">
    <div class="flex items-center justify-between mb-2">
      <span class="t-label text-ink-muted">NCM (classificação fiscal)</span>
      <span v-if="ncm && ncm.selo !== 'manual'" class="t-small text-ink-muted">{{ Math.round(ncm.confianca * 100) }}%</span>
    </div>

    <div v-if="!ncm" class="t-small text-ink-muted">Ainda sem sugestão.</div>
    <template v-else>
      <div class="flex flex-wrap items-center gap-2">
        <span class="t-code text-[15px]">{{ ncm.ncm || '—' }}</span>
        <StatusBadge :selo="ncm.selo" />
      </div>
      <div v-if="ncm.descricao" class="mt-1">{{ ncm.descricao }}</div>
      <div v-if="ncm.caminho?.length" class="t-small text-ink-muted mt-0.5">{{ ncm.caminho.join(' › ') }}</div>
      <div v-if="ncm.decisao" class="t-small text-ink-muted mt-1">
        Definido por {{ ncm.decisao.usuario }} em {{ absoluto(ncm.decisao.quando) }}
        <template v-if="ncm.decisao.ncm_sugerido && ncm.decisao.ncm_sugerido !== ncm.decisao.ncm_final"> (sugestão era {{ ncm.decisao.ncm_sugerido }})</template>
      </div>

      <!-- Divergência ou informação faltante -->
      <div v-if="ncm.faltando || ncm.diverge_historico" class="mt-3 bg-warning-soft text-warning rounded-md p-3 t-small space-y-1">
        <div v-if="ncm.faltando" class="flex gap-2"><HelpCircle :size="16" class="shrink-0 mt-px" />{{ ncm.faltando.pergunta }}</div>
        <div v-if="ncm.diverge_historico && ncm.historico_familia" class="flex gap-2">
          <GitCompare :size="16" class="shrink-0 mt-px" />
          A família usa <span class="t-code-small">{{ ncm.historico_familia.ncm }}</span> em {{ ncm.historico_familia.itens }} item(ns) no RM.
        </div>
      </div>

      <!-- Justificativa -->
      <button type="button" class="mt-3 t-small font-medium text-brand-ink hover:underline inline-flex items-center gap-1" :aria-expanded="aberta" @click="aberta = !aberta">
        <ChevronRight :size="14" class="transition-transform" :class="aberta ? 'rotate-90' : ''" /> Ver justificativa
      </button>
      <div v-if="aberta" class="mt-2 bg-surface-2 rounded-md p-3 space-y-2 t-small">
        <div class="flex flex-wrap gap-1">
          <span v-for="r in ncm.rgi" :key="r" class="h-5 px-1.5 inline-flex items-center rounded-sm bg-surface border border-border t-code-small">{{ r }}</span>
        </div>
        <p>{{ ncm.justificativa }}</p>
        <div v-if="ncm.alternativas?.length">
          <div class="t-label text-ink-muted mb-1">Alternativas descartadas</div>
          <ul class="space-y-1">
            <li v-for="alt in ncm.alternativas" :key="alt.ncm"><span class="t-code-small">{{ alt.ncm }}</span> {{ alt.descricao }} — <span class="text-ink-muted">{{ alt.motivo }}</span></li>
          </ul>
        </div>
        <div class="t-code-small text-ink-muted">Modelo {{ ncm.modelo }} · Tabela {{ ncm.versao_tabela }}</div>
      </div>

      <!-- Ações do revisor -->
      <div v-if="podeDecidir && ncm.selo !== 'manual'" class="mt-3 space-y-2">
        <div class="flex flex-wrap gap-2">
          <button type="button" class="btn btn-primary btn-sm" :disabled="ocupado || !ncm.ncm" @click="decidir('aceitar')">Aceitar</button>
          <button v-if="ncm.alternativas?.length" type="button" class="btn btn-secondary btn-sm" :disabled="ocupado" @click="modo = modo === 'alt' ? null : 'alt'">Escolher alternativa</button>
          <button type="button" class="btn btn-ghost btn-sm" :disabled="ocupado" @click="modo = modo === 'busca' ? null : 'busca'">Buscar outro NCM</button>
        </div>
        <div v-if="modo === 'alt'" class="space-y-1">
          <button v-for="alt in ncm.alternativas" :key="alt.ncm" type="button" class="w-full text-left rounded-md border border-border hover:bg-surface-2 px-3 py-2" @click="decidir('alternativa', alt.ncm)">
            <span class="t-code">{{ alt.ncm }}</span> <span class="t-small text-ink-muted">{{ alt.descricao }}</span>
          </button>
        </div>
        <div v-if="modo === 'busca'" class="relative">
          <input v-model="busca" class="input" placeholder="Código ou descrição (só NCM vigente)" aria-label="Buscar NCM" @input="pesquisar" />
          <div v-if="resultados.length" class="absolute z-20 left-0 right-0 mt-1 card shadow-overlay max-h-64 overflow-auto scroll-fino">
            <button v-for="r in resultados" :key="r.ncm" type="button" class="w-full text-left px-3 py-2 hover:bg-surface-2" @click="decidir('manual', r.ncm)">
              <span class="t-code">{{ r.ncm }}</span> <span class="t-small">{{ r.descricao }}</span>
              <div class="t-label font-normal text-ink-muted truncate">{{ r.caminho.join(' › ') }}</div>
            </button>
          </div>
        </div>
      </div>
      <p v-if="erro" class="t-small text-danger mt-2">{{ erro }}</p>
    </template>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue';
import { ChevronRight, GitCompare, HelpCircle } from 'lucide-vue-next';
import StatusBadge from './StatusBadge.vue';
import { api } from '../utils/api.js';
import { absoluto } from '../utils/formato.js';

const props = defineProps({
  material: { type: Object, required: true },
  podeDecidir: { type: Boolean, default: false },
});
const emit = defineEmits(['atualizado']);

const ncm = computed(() => props.material.ncm);
const aberta = ref(false);
const modo = ref(null);
const busca = ref('');
const resultados = ref([]);
const ocupado = ref(false);
const erro = ref('');
let timer;

function pesquisar() {
  clearTimeout(timer);
  timer = setTimeout(async () => {
    resultados.value = busca.value.trim().length < 2 ? [] : await api('ncm?q=' + encodeURIComponent(busca.value));
  }, 200);
}

async function decidir(acao, codigo = null) {
  ocupado.value = true;
  erro.value = '';
  try {
    const m = await api(`materiais/${props.material.id}/ncm/decidir`, { metodo: 'POST', corpo: { acao, ncm: codigo } });
    modo.value = null;
    resultados.value = [];
    emit('atualizado', m);
  } catch (e) {
    erro.value = e.message;
  } finally {
    ocupado.value = false;
  }
}
</script>
