<template>
  <div class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" :aria-label="'Requisição #' + id" @keydown.esc="$emit('fechar')">
    <div class="absolute inset-0 bg-black/40" @click="$emit('fechar')"></div>
    <div class="relative w-full max-w-[560px] h-full bg-bg shadow-overlay flex flex-col">
      <div class="h-header shrink-0 bg-surface border-b border-border px-4 flex items-center gap-2">
        <span class="font-semibold">Requisição #{{ id }}</span>
        <span v-if="m" class="t-small text-ink-muted">· {{ m.solicitante.nome }} · {{ absoluto(m.criado_em) }}</span>
        <button ref="fechar" type="button" class="ml-auto w-9 h-9 inline-flex items-center justify-center rounded-md hover:bg-surface-2" aria-label="Fechar" @click="$emit('fechar')"><X :size="18" /></button>
      </div>

      <div v-if="!m" class="p-6 t-small text-ink-muted">Carregando…</div>
      <div v-else class="flex-1 overflow-y-auto scroll-fino p-4 space-y-4">
        <MaterialCard
          :material="m"
          :editavel="editavel"
          :mostrar-acoes="donoEditando"
          :ocupado="ocupado"
          @atualizado="atualizar"
          @enviar="acao('enviar')"
          @descartar="descartar"
          @abrir="$emit('abrir', $event)"
        >
          <template #extra>
            <NcmField :material="m" :pode-decidir="podeDecidirNcm" @atualizado="atualizar" />
          </template>
        </MaterialCard>

        <!-- Aprovação -->
        <section v-if="podeAprovar && m.status === 'em_aprovacao'" class="card p-4 space-y-3">
          <h3 class="t-h2 text-[15px]">Aprovação</h3>
          <p class="t-small text-ink-muted">Ao aprovar, o material segue direto para o RM se o NCM estiver liberado. Se o NCM estiver em revisão, decida o NCM acima antes.</p>
          <div v-if="devolvendo" class="space-y-2">
            <textarea v-model="motivo" rows="3" class="input" placeholder="O que precisa ser ajustado?" aria-label="Motivo da devolução"></textarea>
            <div class="flex gap-2 justify-end">
              <button type="button" class="btn btn-ghost btn-sm" @click="devolvendo = false">Cancelar</button>
              <button type="button" class="btn btn-primary btn-sm" :disabled="ocupado || !motivo.trim()" @click="acao('devolver', { motivo })">Devolver</button>
            </div>
          </div>
          <div v-else class="flex flex-wrap gap-2 justify-end">
            <button type="button" class="btn btn-ghost" :disabled="ocupado" @click="descartar">Descartar</button>
            <button type="button" class="btn btn-secondary" :disabled="ocupado" @click="devolvendo = true">Devolver</button>
            <button type="button" class="btn btn-primary" :disabled="ocupado || (m.faltantes || []).length > 0" @click="acao('aprovar')"><Check :size="16" /> Aprovar</button>
          </div>
        </section>

        <!-- Envio ao RM -->
        <section v-if="podeAprovar && ['aprovada', 'erro_integracao'].includes(m.status)" class="card p-4 space-y-2">
          <h3 class="t-h2 text-[15px]">Envio ao TOTVS RM e uMov</h3>
          <p v-if="m.bloqueio_rm" class="t-small text-warning flex gap-2"><Lock :size="16" class="shrink-0 mt-px" />{{ m.bloqueio_rm }}</p>
          <div class="flex justify-end">
            <button type="button" class="btn btn-primary" :disabled="ocupado || !!m.bloqueio_rm" :title="m.bloqueio_rm || ''" @click="acao('enviar-rm')">
              <RefreshCw :size="16" /> {{ m.status === 'erro_integracao' ? 'Reenviar ao RM' : 'Enviar ao RM' }}
            </button>
          </div>
        </section>

        <p v-if="erro" role="alert" class="t-small text-danger">{{ erro }}</p>

        <!-- Histórico -->
        <section class="card p-4">
          <h3 class="t-label text-ink-muted mb-3">Histórico</h3>
          <ol class="space-y-3">
            <li v-for="(h, i) in [...m.historico].reverse()" :key="i" class="flex gap-3">
              <span class="w-2 h-2 rounded-full mt-1.5 shrink-0" :class="i === 0 ? 'bg-brand' : 'bg-border-strong'"></span>
              <div class="min-w-0">
                <div class="t-small"><b class="font-semibold">{{ h.acao }}</b> · {{ h.quem }}</div>
                <div v-if="h.detalhe" class="t-small text-ink-muted break-words">{{ h.detalhe }}</div>
                <div class="t-code-small text-ink-muted">{{ absoluto(h.quando) }}</div>
              </div>
            </li>
          </ol>
        </section>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Check, Lock, RefreshCw, X } from 'lucide-vue-next';
import MaterialCard from './MaterialCard.vue';
import NcmField from './NcmField.vue';
import { api, sessao } from '../utils/api.js';
import { absoluto } from '../utils/formato.js';

const props = defineProps({ id: { type: Number, required: true } });
const emit = defineEmits(['fechar', 'mudou', 'abrir']);

const m = ref(null);
const ocupado = ref(false);
const erro = ref('');
const devolvendo = ref(false);
const motivo = ref('');
const fechar = ref(null);

const u = computed(() => sessao.usuario);
const podeAprovar = computed(() => u.value.menus.includes('aprovacao'));
const podeDecidirNcm = computed(() => podeAprovar.value && m.value && !['enviado_rm', 'descartada', 'rascunho'].includes(m.value.status));
const dono = computed(() => m.value && u.value.menus.includes('chat') && Number(m.value.solicitante.id) === Number(u.value.id));
const donoEditando = computed(() => dono.value && ['rascunho', 'devolvida'].includes(m.value.status));
const editavel = computed(() => donoEditando.value || (podeAprovar.value && m.value?.status === 'em_aprovacao'));

async function carregar() {
  m.value = null;
  erro.value = '';
  devolvendo.value = false;
  m.value = await api('materiais/' + props.id);
}
onMounted(() => { carregar(); fechar.value?.focus(); });
watch(() => props.id, carregar);

async function atualizar(novo) {
  // recarrega para trazer bloqueio_rm e classe
  m.value = await api('materiais/' + novo.id);
  emit('mudou');
}

async function acao(nome, corpo) {
  ocupado.value = true;
  erro.value = '';
  try {
    const r = await api(`materiais/${props.id}/${nome}`, { metodo: 'POST', corpo });
    devolvendo.value = false;
    motivo.value = '';
    await atualizar(r);
  } catch (e) {
    erro.value = e.message;
  } finally {
    ocupado.value = false;
  }
}

function descartar() {
  if (confirm('Descartar esta requisição? Ela fica no histórico, riscada.')) acao('descartar');
}
</script>
