<template>
  <div class="max-w-content mx-auto">
    <PageHeader titulo="Requisições" subtitulo="Tudo que foi cadastrado pelo chat, do rascunho ao envio ao RM." eyebrow="Cadastro">
      <button v-if="usuario.menus.includes('chat')" type="button" class="btn btn-primary" @click="$emit('ir', 'chat')"><Plus :size="16" /> Nova requisição</button>
    </PageHeader>

    <div class="flex flex-wrap items-center gap-3 mb-4">
      <div class="segmento" role="group" aria-label="Filtrar por situação">
        <button v-for="f in filtros" :key="f.id" type="button" :aria-pressed="filtro === f.id" @click="filtro = f.id">
          {{ f.rotulo }}<span v-if="contagem[f.id]" class="ml-1 opacity-70">{{ contagem[f.id] }}</span>
        </button>
      </div>
      <label class="inline-flex items-center gap-2 t-small ml-auto cursor-pointer">
        <input v-model="meus" type="checkbox" class="w-4 h-4 accent-[var(--action)]" /> Só as minhas
      </label>
    </div>
    <p v-if="busca" class="t-small text-ink-muted mb-3">Resultados para “{{ busca }}” <button type="button" class="text-brand-ink hover:underline ml-1" @click="$emit('limpar-busca')">limpar</button></p>

    <MateriaisTabela :materiais="filtrados" vazio="Nenhuma requisição com esse filtro." @abrir="$emit('abrir', $event)" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Plus } from 'lucide-vue-next';
import PageHeader from '../components/PageHeader.vue';
import MateriaisTabela from '../components/MateriaisTabela.vue';
import { api } from '../utils/api.js';

const props = defineProps({ usuario: Object, busca: String, versao: Number });
defineEmits(['abrir', 'ir', 'limpar-busca']);

const filtros = [
  { id: 'todas', rotulo: 'Todas', status: null },
  { id: 'rascunho', rotulo: 'Rascunhos', status: ['rascunho'] },
  { id: 'em_aprovacao', rotulo: 'Em aprovação', status: ['em_aprovacao'] },
  { id: 'devolvida', rotulo: 'Devolvidas', status: ['devolvida'] },
  { id: 'aprovada', rotulo: 'Aprovadas', status: ['aprovada'] },
  { id: 'enviado_rm', rotulo: 'Enviadas ao RM', status: ['enviado_rm'] },
  { id: 'erro_integracao', rotulo: 'Com erro', status: ['erro_integracao'] },
  { id: 'descartada', rotulo: 'Descartadas', status: ['descartada'] },
];
const filtro = ref('todas');
const meus = ref(props.usuario.perfil === 'cadastro');
const lista = ref([]);

async function carregar() {
  const q = new URLSearchParams();
  if (props.busca) q.set('q', props.busca);
  if (meus.value) q.set('meus', '1');
  lista.value = await api('materiais?' + q.toString());
}
onMounted(carregar);
watch(() => [props.busca, meus.value, props.versao], carregar);

const contagem = computed(() => {
  const c = { todas: lista.value.length };
  for (const m of lista.value) c[m.status] = (c[m.status] || 0) + 1;
  return c;
});
const filtrados = computed(() => {
  const f = filtros.find((x) => x.id === filtro.value);
  return f.status ? lista.value.filter((m) => f.status.includes(m.status)) : lista.value;
});
</script>
