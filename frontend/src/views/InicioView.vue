<template>
  <div class="max-w-content mx-auto">
    <PageHeader :titulo="saudacao" :subtitulo="usuario.setor" eyebrow="Início" />

    <!-- Banner de destaque -->
    <div class="rounded-xl p-6 md:p-8 text-white flex flex-wrap items-center justify-between gap-4 mb-6" style="background: linear-gradient(120deg, var(--brand-deep), var(--brand))">
      <div class="max-w-xl">
        <div class="eyebrow text-white/70 mb-2">{{ tenant.productName }}</div>
        <p class="text-[20px] leading-7 font-semibold tracking-tight">{{ fraseBanner }}</p>
      </div>
      <div class="flex gap-2">
        <button v-if="podeAprovar && resumo?.aguardando_aprovacao" type="button" class="btn bg-white text-[#18181b] hover:bg-white/90" @click="$emit('ir', 'aprovacao')">Ver aprovações</button>
        <button v-if="podeChat" type="button" class="btn border-white/40 text-white hover:bg-white/10" @click="$emit('ir', 'chat')">
          <MessageSquarePlus :size="16" /> Cadastrar com o {{ tenant.assistantName }}
        </button>
      </div>
    </div>

    <!-- Indicadores -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
      <button v-for="k in kpis" :key="k.rotulo" type="button" class="card p-4 text-left hover:border-border-strong transition-colors" @click="$emit('ir', k.destino)">
        <div class="flex items-center justify-between">
          <span class="t-label text-ink-muted">{{ k.rotulo }}</span>
          <component :is="k.icone" :size="16" class="text-ink-muted" />
        </div>
        <div class="text-[28px] leading-9 font-semibold mt-1 tabular-nums">{{ k.valor ?? '–' }}</div>
        <div class="t-small text-ink-muted">{{ k.ajuda }}</div>
      </button>
    </div>

    <div class="grid lg:grid-cols-5 gap-4">
      <!-- Minhas requisições -->
      <section class="card lg:col-span-3">
        <header class="px-4 h-12 flex items-center justify-between border-b border-border">
          <h2 class="t-h2 text-[15px]">{{ podeChat ? 'Minhas requisições' : 'Movimentação recente' }}</h2>
          <button type="button" class="t-small font-medium text-brand-ink hover:underline" @click="$emit('ir', 'requisicoes')">Ver todas</button>
        </header>
        <ul v-if="recentes.length">
          <li v-for="m in recentes" :key="m.id">
            <button type="button" class="w-full text-left px-4 py-3 flex items-center gap-3 border-b border-border last:border-0 hover:bg-surface-2" @click="$emit('abrir', m.id)">
              <div class="min-w-0 flex-1">
                <div class="t-code truncate">{{ m.descricao_curta || m.classe_nome }}</div>
                <div class="t-small text-ink-muted">#{{ m.id }} · {{ m.classe_nome }} · {{ relativo(m.atualizado_em) }}</div>
              </div>
              <StatusBadge :status="m.status" />
            </button>
          </li>
        </ul>
        <p v-else class="p-6 t-small text-ink-muted">Você ainda não tem requisições abertas.</p>
      </section>

      <!-- Gráfico -->
      <section class="card lg:col-span-2 p-4">
        <h2 class="t-h2 text-[15px]">Cadastros por mês</h2>
        <div class="flex gap-4 t-small text-ink-muted mt-1 mb-4">
          <span><i class="inline-block w-2.5 h-2.5 rounded-sm bg-chart-done mr-1.5"></i>Enviados ao RM</span>
          <span><i class="inline-block w-2.5 h-2.5 rounded-sm bg-chart-pending mr-1.5"></i>Pendentes</span>
        </div>
        <div class="flex items-end gap-3 h-40" role="img" :aria-label="descricaoGrafico">
          <div v-for="s in resumo?.serie || []" :key="s.mes" class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
            <div class="w-full max-w-[28px] flex flex-col justify-end rounded-sm overflow-hidden" :style="{ height: altura(s.enviados + s.pendentes) }">
              <div class="bg-chart-pending" :style="{ flex: s.pendentes }"></div>
              <div class="bg-chart-done" :style="{ flex: s.enviados }"></div>
            </div>
            <span class="t-code-small text-ink-muted">{{ s.mes.slice(0, 2) }}</span>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { AlertTriangle, CheckCheck, MessageSquarePlus, Package, Undo2 } from 'lucide-vue-next';
import PageHeader from '../components/PageHeader.vue';
import StatusBadge from '../components/StatusBadge.vue';
import { api } from '../utils/api.js';
import { relativo } from '../utils/formato.js';
import { tenant } from '../utils/tema.js';

const props = defineProps({ usuario: Object });
defineEmits(['ir', 'abrir']);

const resumo = ref(null);
onMounted(async () => { resumo.value = await api('resumo'); });

const podeAprovar = computed(() => props.usuario.menus.includes('aprovacao'));
const podeChat = computed(() => props.usuario.menus.includes('chat'));
const recentes = computed(() => (podeChat.value ? resumo.value?.meus_recentes : resumo.value?.recentes) || []);
const primeiroNome = computed(() => props.usuario.nome.split(' ')[0]);
const saudacao = computed(() => {
  const h = new Date().getHours();
  return `${h < 12 ? 'Bom dia' : h < 18 ? 'Boa tarde' : 'Boa noite'}, ${primeiroNome.value}`;
});

const fraseBanner = computed(() => {
  const r = resumo.value;
  if (!r) return '…';
  if (podeAprovar.value && r.aguardando_aprovacao) return `Hoje ${r.aguardando_aprovacao} ${r.aguardando_aprovacao === 1 ? 'material aguarda' : 'materiais aguardam'} sua aprovação.`;
  if (!podeChat.value) return `${r.itens_catalogo} itens no catálogo. Use a busca para encontrar por descrição, código ERP ou NCM.`;
  return `Precisa de um material novo? Descreva para o ${tenant.assistantName} e ele monta o cadastro.`;
});

const kpis = computed(() => {
  const r = resumo.value || { por_status: {} };
  return [
    { rotulo: 'Em aprovação', valor: r.por_status?.em_aprovacao, ajuda: 'aguardando aprovador', icone: CheckCheck, destino: podeAprovar.value ? 'aprovacao' : 'requisicoes' },
    { rotulo: 'Devolvidas', valor: r.por_status?.devolvida, ajuda: 'precisam de ajuste', icone: Undo2, destino: 'requisicoes' },
    { rotulo: 'NCM em revisão', valor: r.revisao_ncm, ajuda: 'aguardando decisão', icone: AlertTriangle, destino: podeAprovar.value ? 'aprovacao' : 'requisicoes' },
    { rotulo: 'Itens no catálogo', valor: r.itens_catalogo, ajuda: 'enviados ao RM', icone: Package, destino: 'itens' },
  ];
});

const maximo = computed(() => Math.max(1, ...(resumo.value?.serie || []).map((s) => s.enviados + s.pendentes)));
const altura = (n) => (n ? Math.max(6, (n / maximo.value) * 100) : 2) + '%';
const descricaoGrafico = computed(() => (resumo.value?.serie || []).map((s) => `${s.mes}: ${s.enviados} enviados, ${s.pendentes} pendentes`).join('; '));
</script>
