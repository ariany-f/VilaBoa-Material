<template>
  <div class="max-w-content mx-auto">
    <PageHeader titulo="Aprovação" subtitulo="Revise o cadastro, decida o NCM e libere para o RM." eyebrow="Gestão" />

    <div class="segmento mb-4" role="group" aria-label="Fila">
      <button v-for="a in abas" :key="a.id" type="button" :aria-pressed="aba === a.id" @click="aba = a.id">
        {{ a.rotulo }}<span v-if="fila(a.id).length" class="ml-1 opacity-70">{{ fila(a.id).length }}</span>
      </button>
    </div>

    <p class="t-small text-ink-muted mb-3">{{ abas.find((a) => a.id === aba).ajuda }}</p>
    <MateriaisTabela :materiais="fila(aba)" :vazio="abas.find((a) => a.id === aba).vazio" @abrir="$emit('abrir', $event)" />
  </div>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue';
import PageHeader from '../components/PageHeader.vue';
import MateriaisTabela from '../components/MateriaisTabela.vue';
import { api } from '../utils/api.js';

const props = defineProps({ usuario: Object, versao: Number });
defineEmits(['abrir']);

const abas = [
  { id: 'aprovar', rotulo: 'Aguardando aprovação', ajuda: 'Requisições enviadas pelos solicitantes. Aprovar, devolver com motivo ou descartar.', vazio: 'Nenhuma requisição aguardando aprovação.' },
  { id: 'ncm', rotulo: 'Revisão de NCM', ajuda: 'Materiais com NCM sugerido para revisão, revisão obrigatória ou extinto. Nenhum deles vai ao RM antes de alguém aceitar ou trocar o código.', vazio: 'Nenhum NCM pendente de revisão.' },
  { id: 'erros', rotulo: 'Erros de integração', ajuda: 'Aprovados que falharam no envio ao RM ou ao uMov. Abra e use “Reenviar ao RM”.', vazio: 'Nenhum erro de integração.' },
];
const aba = ref('aprovar');
const lista = ref([]);

async function carregar() { lista.value = await api('materiais?status=em_aprovacao,aprovada,erro_integracao'); }
onMounted(carregar);
watch(() => props.versao, carregar);

function fila(id) {
  if (id === 'aprovar') return lista.value.filter((m) => m.status === 'em_aprovacao');
  if (id === 'erros') return lista.value.filter((m) => m.status === 'erro_integracao');
  return lista.value.filter((m) => ['revisar', 'revisao_obrigatoria', 'extinto'].includes(m.ncm?.selo));
}
</script>
