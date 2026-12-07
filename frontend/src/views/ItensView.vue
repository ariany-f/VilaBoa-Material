<template>
  <div class="max-w-content mx-auto">
    <PageHeader titulo="Itens" subtitulo="Materiais já cadastrados no TOTVS RM pelo catálogo." eyebrow="Cadastro" />

    <div class="flex flex-wrap items-center gap-3 mb-4">
      <label class="relative w-full sm:w-80">
        <span class="sr-only">Filtrar itens</span>
        <Search :size="16" class="absolute left-3 top-1/2 -translate-y-1/2 text-ink-muted" />
        <input v-model="filtro" class="input pl-9" placeholder="Filtrar por descrição, código ou NCM" />
      </label>
      <select v-model="classe" class="input w-auto" aria-label="Classe">
        <option value="">Todas as classes</option>
        <option v-for="c in dicionario.classes" :key="c.id" :value="c.id">{{ c.nome }}</option>
      </select>
      <span class="t-small text-ink-muted ml-auto">{{ filtrados.length }} {{ filtrados.length === 1 ? 'item' : 'itens' }}</span>
    </div>

    <MateriaisTabela modo="itens" :materiais="filtrados" vazio="Nenhum item encontrado." @abrir="$emit('abrir', $event)" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Search } from 'lucide-vue-next';
import PageHeader from '../components/PageHeader.vue';
import MateriaisTabela from '../components/MateriaisTabela.vue';
import { api } from '../utils/api.js';
import { dicionario } from '../utils/dicionario.js';

const props = defineProps({ busca: String, versao: Number });
defineEmits(['abrir']);

const lista = ref([]);
const filtro = ref(props.busca || '');
const classe = ref('');
watch(() => props.busca, (b) => (filtro.value = b || ''));

async function carregar() { lista.value = await api('materiais?status=enviado_rm'); }
onMounted(carregar);
watch(() => props.versao, carregar);

const norm = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
const filtrados = computed(() => {
  const q = norm(filtro.value);
  return lista.value.filter((m) =>
    (!classe.value || Number(m.classe_id) === Number(classe.value)) &&
    (!q || norm(`${m.descricao_curta} ${m.codigo_erp} ${m.ncm?.ncm} ${m.classe_nome}`).includes(q))
  );
});
</script>
