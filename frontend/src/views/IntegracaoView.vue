<template>
  <div class="max-w-content mx-auto">
    <PageHeader titulo="Integração" subtitulo="Envios ao TOTVS RM (cadastro de produto) e ao uMov (sincronização de itens)." eyebrow="Sistema">
      <button type="button" class="btn btn-secondary" @click="carregar"><RefreshCw :size="16" /> Atualizar</button>
    </PageHeader>

    <div class="grid sm:grid-cols-3 gap-4 mb-6">
      <div v-for="s in sistemas" :key="s.nome" class="card p-4">
        <div class="t-label text-ink-muted">{{ s.nome }}</div>
        <div class="flex items-center gap-2 mt-1">
          <span class="w-2 h-2 rounded-full" :class="s.modo === 'real' ? 'bg-success' : 'bg-chart-pending'"></span>
          <span class="font-semibold">{{ s.modo === 'real' ? 'Conectado' : 'Modo simulado' }}</span>
        </div>
        <div class="t-small text-ink-muted mt-1">{{ s.ajuda }}</div>
      </div>
    </div>

    <div class="card overflow-hidden">
      <div class="overflow-x-auto scroll-fino">
        <table class="tabela min-w-[760px]">
          <thead><tr><th class="w-36">Quando</th><th class="w-24">Sistema</th><th>Material</th><th>Resultado</th><th class="w-32">Por</th></tr></thead>
          <tbody>
            <tr v-for="l in log" :key="l.id" @click="$emit('abrir', l.material_id)">
              <td class="t-code-small text-ink-muted">{{ absoluto(l.quando) }}</td>
              <td class="t-small">{{ l.sistema }}</td>
              <td><span class="t-code-small text-ink-muted mr-2">#{{ l.material_id }}</span><span class="t-code">{{ l.descricao_curta }}</span></td>
              <td>
                <span class="inline-flex items-center gap-1.5 t-small" :class="l.resultado === 'sucesso' ? 'text-success' : 'text-danger'">
                  <span class="w-1.5 h-1.5 rounded-full bg-current"></span>{{ l.mensagem }}
                </span>
              </td>
              <td class="t-small truncate">{{ l.usuario }}</td>
            </tr>
            <tr v-if="!log.length" class="cursor-default"><td colspan="5" class="text-center t-small text-ink-muted !h-24">Nenhum envio ainda.</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { RefreshCw } from 'lucide-vue-next';
import PageHeader from '../components/PageHeader.vue';
import { api } from '../utils/api.js';
import { absoluto } from '../utils/formato.js';

const props = defineProps({ status: Object, versao: Number });
defineEmits(['abrir']);

const log = ref([]);
const modo = ref({});
async function carregar() {
  const r = await api('integracao');
  log.value = r.log;
  modo.value = r.modo;
}
onMounted(carregar);
watch(() => props.versao, carregar);

const sistemas = computed(() => [
  { nome: 'TOTVS RM', modo: modo.value.rm, ajuda: 'TOTVS_RM_API_URL no .env' },
  { nome: 'uMov', modo: modo.value.umov, ajuda: 'UMOV_API_URL no .env' },
  {
    nome: 'Hermes (IA)',
    modo: props.status?.hermes && props.status.hermes !== 'mock' ? 'real' : 'simulado',
    ajuda: { remoto: `VPS · ${props.status?.modelo}`, anthropic: `Claude · ${props.status?.modelo}` }[props.status?.hermes] || 'Regras locais · HERMES_PROVIDER=remoto para usar a VPS',
  },
]);
</script>
