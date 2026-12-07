<template>
  <section class="card overflow-hidden" aria-label="Rascunho do material">
    <!-- Cabeçalho -->
    <header class="p-4 border-b border-border flex justify-between gap-2 items-start">
      <div class="min-w-0">
        <div class="eyebrow text-brand-ink truncate">{{ material.classe_caminho }}</div>
        <h2 class="t-h2 mt-0.5">{{ material.classe_nome }}</h2>
        <div class="t-code-small text-ink-muted mt-1">#{{ material.id }} · {{ material.unidade }}</div>
      </div>
      <StatusBadge :status="material.status" :codigo="material.status === 'enviado_rm' ? material.codigo_erp : null" />
    </header>

    <!-- Devolução -->
    <div v-if="material.status === 'devolvida' && material.motivo_devolucao" class="mx-4 mt-4 flex gap-2 bg-warning-soft text-warning rounded-md p-3 t-small">
      <Undo2 :size="16" class="shrink-0 mt-0.5" aria-hidden="true" />
      <span><b class="font-semibold">Devolvida.</b> {{ material.motivo_devolucao }}</span>
    </div>
    <div v-if="material.status === 'erro_integracao' && material.erro_integracao" class="mx-4 mt-4 flex gap-2 bg-danger-soft text-danger rounded-md p-3 t-small">
      <AlertTriangle :size="16" class="shrink-0 mt-0.5" aria-hidden="true" />
      <span><b class="font-semibold">Erro no {{ material.erro_integracao.sistema }}.</b> {{ material.erro_integracao.mensagem }}</span>
    </div>

    <!-- Atributos -->
    <div class="p-4 border-b border-border">
      <div class="flex items-center justify-between mb-2">
        <span class="t-label text-ink-muted">Atributos</span>
        <button v-if="editavel && pendentesIa.length" type="button" class="t-label text-accent-ink hover:underline" @click="confirmarTodos">
          Confirmar sugestões da IA
        </button>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div
          v-for="a in atributos"
          :key="a.chave"
          class="relative rounded-md px-3 py-1.5 border transition-colors"
          :class="[
            a.estado === 'ia' ? 'bg-accent-soft border-transparent' : a.estado === 'falta' ? 'border-dashed border-danger' : 'border-border',
            piscando.has(a.chave) ? 'pisca' : '',
            editavel ? 'cursor-pointer hover:border-border-strong' : '',
          ]"
          @click="editavel && editar(a)"
        >
          <div class="t-label font-normal flex items-center gap-1" :class="a.estado === 'ia' ? 'text-accent-ink' : 'text-ink-muted'">
            <span class="truncate">{{ a.nome }}{{ a.obrigatorio && a.estado === 'falta' ? ' *' : '' }}{{ a.estado === 'ia' ? ' · IA' : '' }}</span>
            <button
              v-if="editavel && a.estado === 'ia'"
              type="button"
              class="ml-auto -mr-1 w-5 h-5 inline-flex items-center justify-center rounded-sm hover:bg-surface"
              :title="'Confirmar ' + a.nome"
              :aria-label="'Confirmar ' + a.nome"
              @click.stop="confirmar([a.chave])"
            ><Check :size="12" :stroke-width="2.5" /></button>
          </div>

          <!-- Edição inline -->
          <template v-if="editando === a.chave">
            <select
              v-if="!a.livre"
              ref="campo"
              class="w-full bg-transparent font-medium outline-none -ml-0.5"
              :value="a.valor || ''"
              @change="salvar(a.chave, $event.target.value)"
              @blur="editando = null"
              @click.stop
            >
              <option value="" disabled>Escolha…</option>
              <option v-for="op in a.opcoes" :key="op[0]" :value="op[0]">{{ op[0] }}</option>
            </select>
            <input
              v-else
              ref="campo"
              class="w-full bg-transparent font-medium outline-none"
              :value="a.valor || ''"
              inputmode="numeric"
              @keydown.enter="salvar(a.chave, $event.target.value)"
              @blur="salvar(a.chave, $event.target.value)"
              @click.stop
            />
          </template>
          <div v-else class="font-medium truncate" :class="a.estado === 'falta' ? 'text-danger' : ''">
            {{ a.valor || (a.obrigatorio ? 'Falta preencher' : '—') }}
          </div>
        </div>
      </div>
      <div class="flex flex-wrap gap-x-3 gap-y-1 t-label font-normal text-ink-muted mt-2">
        <span><i class="inline-block w-2.5 h-2.5 rounded-[3px] bg-accent-soft align-[-1px] mr-1"></i>Sugerido pela IA, revisar</span>
        <span><i class="inline-block w-2.5 h-2.5 rounded-[3px] border border-dashed border-danger align-[-1px] mr-1"></i>Obrigatório</span>
      </div>
    </div>

    <!-- Descrição (gerada pelo servidor) -->
    <div class="p-4 border-b border-border">
      <div class="flex items-center justify-between mb-2">
        <span class="t-label text-ink-muted">Descrição curta (gerada)</span>
        <button v-if="material.descricao_curta" type="button" class="t-label text-ink-muted hover:text-ink inline-flex items-center gap-1" @click="copiar">
          <Copy :size="12" /> {{ copiado ? 'Copiado' : 'Copiar' }}
        </button>
      </div>
      <div class="t-code bg-surface-2 rounded-md p-3 min-h-[42px]" :class="piscaDesc ? 'pisca' : ''">{{ material.descricao_curta || '—' }}</div>
      <div v-if="material.descricao_longa" class="t-code-small text-ink-muted whitespace-pre-line mt-2 leading-[18px]">{{ material.descricao_longa }}</div>
      <div class="flex flex-wrap items-center gap-x-4 gap-y-1 t-code-small text-ink-muted mt-2">
        <span>NCM {{ material.ncm?.ncm || '—' }}</span>
        <StatusBadge v-if="material.ncm" :selo="material.ncm.selo" :sufixo="material.ncm.selo !== 'manual' ? Math.round(material.ncm.confianca * 100) + '%' : null" />
        <span>{{ material.unidade }}</span>
        <span>ERP {{ material.codigo_erp || '—' }}</span>
      </div>
    </div>

    <!-- Duplicados -->
    <div v-if="material.duplicados?.length" class="p-4 border-b border-border space-y-2">
      <button
        v-for="d in material.duplicados"
        :key="d.id"
        type="button"
        class="w-full text-left flex gap-2 bg-warning-soft text-warning rounded-md p-3 t-small hover:opacity-90"
        @click="$emit('abrir', d.id)"
      >
        <AlertTriangle :size="16" class="shrink-0 mt-0.5" aria-hidden="true" />
        <span>
          <b class="font-semibold">{{ d.identico ? 'Já existe.' : 'Possível duplicado.' }}</b>
          <code class="t-code-small mx-1">{{ d.codigo_erp || '#' + d.id }}</code>{{ d.descricao_curta }}
          <template v-if="d.diferencas.length"> difere só em {{ d.diferencas.map((x) => x.atributo.toLowerCase() + ' (' + x.existente + ')').join(', ') }}.</template>
        </span>
      </button>
    </div>

    <slot name="extra" />

    <!-- Ações -->
    <footer v-if="mostrarAcoes" class="p-4 flex flex-wrap items-center justify-end gap-2">
      <p v-if="erro" class="w-full t-small text-danger">{{ erro }}</p>
      <p v-else-if="motivoBloqueio" class="w-full t-small text-ink-muted">{{ motivoBloqueio }}</p>
      <button type="button" class="btn btn-ghost" :disabled="ocupado" @click="$emit('descartar')">Descartar</button>
      <button type="button" class="btn btn-primary" :disabled="ocupado || !!motivoBloqueio" :title="motivoBloqueio || ''" @click="$emit('enviar')">
        {{ material.status === 'devolvida' ? 'Reenviar para aprovação' : 'Enviar para aprovação' }}
      </button>
    </footer>
  </section>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { AlertTriangle, Check, Copy, Undo2 } from 'lucide-vue-next';
import StatusBadge from './StatusBadge.vue';
import { api } from '../utils/api.js';
import { classePorId } from '../utils/dicionario.js';

const props = defineProps({
  material: { type: Object, required: true },
  editavel: { type: Boolean, default: false },
  mostrarAcoes: { type: Boolean, default: false },
  ocupado: { type: Boolean, default: false },
});
const emit = defineEmits(['atualizado', 'enviar', 'descartar', 'abrir']);

const editando = ref(null);
const campo = ref(null);
const erro = ref('');
const copiado = ref(false);

const classe = computed(() => props.material.classe || classePorId(props.material.classe_id));

const atributos = computed(() => {
  const vals = props.material.atributos || {};
  return (classe.value?.atributos || []).map((a) => {
    const v = vals[a.chave];
    let estado = 'ok';
    if (!v?.valor) estado = a.obrigatorio ? 'falta' : 'vazio';
    else if (v.origem === 'ia' && !v.revisado) estado = 'ia';
    return { ...a, valor: v?.valor || '', estado };
  });
});
const pendentesIa = computed(() => atributos.value.filter((a) => a.estado === 'ia').map((a) => a.chave));
const faltando = computed(() => atributos.value.filter((a) => a.estado === 'falta'));
const motivoBloqueio = computed(() =>
  faltando.value.length ? `Falta: ${faltando.value.map((a) => a.nome.toLowerCase()).join(', ')}.` : ''
);

// Pisca só o campo que mudou (evento rascunho.atualizado)
const piscando = ref(new Set());
const piscaDesc = ref(false);
watch(
  () => JSON.stringify(props.material.atributos || {}),
  (novo, antigo) => {
    if (!antigo) return;
    const a = JSON.parse(antigo), n = JSON.parse(novo);
    const mudou = Object.keys({ ...a, ...n }).filter((k) => a[k]?.valor !== n[k]?.valor);
    if (!mudou.length) return;
    piscando.value = new Set(mudou);
    setTimeout(() => (piscando.value = new Set()), 650);
  }
);
watch(() => props.material.descricao_curta, (n, a) => {
  if (a === undefined || n === a) return;
  piscaDesc.value = true;
  setTimeout(() => (piscaDesc.value = false), 650);
});

async function editar(a) {
  editando.value = a.chave;
  await nextTick();
  const el = Array.isArray(campo.value) ? campo.value[0] : campo.value;
  el?.focus();
  if (el?.showPicker && !a.livre) { try { el.showPicker(); } catch { /* */ } }
}

async function salvar(chave, valor) {
  if (editando.value !== chave) return;
  editando.value = null;
  const atual = props.material.atributos?.[chave]?.valor || '';
  if ((valor || '') === atual) return;
  await enviarAtributos({ valores: { [chave]: valor } });
}
const confirmar = (chaves) => enviarAtributos({ confirmar: chaves });
const confirmarTodos = () => confirmar(pendentesIa.value);

async function enviarAtributos(corpo) {
  erro.value = '';
  try {
    const m = await api(`materiais/${props.material.id}/atributos`, { metodo: 'PUT', corpo });
    emit('atualizado', m);
  } catch (e) {
    erro.value = e.message;
  }
}

async function copiar() {
  try {
    await navigator.clipboard.writeText(props.material.descricao_curta);
    copiado.value = true;
    setTimeout(() => (copiado.value = false), 1500);
  } catch { /* */ }
}
</script>
