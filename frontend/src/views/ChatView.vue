<template>
  <div class="h-full flex min-h-0">
    <!-- Coluna da conversa -->
    <div class="flex-1 min-w-0 flex flex-col min-h-0">
      <div class="h-12 shrink-0 border-b border-border bg-surface px-4 md:px-6 flex items-center gap-2">
        <HermesAvatar :tamanho="24" />
        <span class="font-semibold">{{ tenant.assistantName }}</span>
        <span class="t-small text-ink-muted hidden sm:inline">· cadastro de materiais</span>
        <div class="ml-auto flex items-center gap-2">
          <select v-if="conversas.length" class="input h-8 w-auto max-w-[220px] t-small" :value="conversaId || ''" aria-label="Conversas anteriores" @change="abrir(Number($event.target.value))">
            <option value="" disabled>Conversas anteriores</option>
            <option v-for="c in conversas" :key="c.id" :value="c.id">{{ c.titulo }}</option>
          </select>
          <button type="button" class="btn btn-secondary btn-sm" @click="nova"><Plus :size="14" /> Nova conversa</button>
        </div>
      </div>

      <div ref="rolagem" class="flex-1 overflow-y-auto scroll-fino">
        <!-- Vazio -->
        <div v-if="!mensagens.length" class="max-w-chat mx-auto px-6 py-12 text-center">
          <HermesAvatar :tamanho="48" class="mx-auto" />
          <h1 class="t-h1 mt-4">Que material você precisa cadastrar?</h1>
          <p class="t-small text-ink-muted mt-1 max-w-md mx-auto">Descreva do seu jeito. Eu monto o cadastro no padrão do RM, procuro duplicados e sugiro o NCM. Pergunto o que faltar, uma coisa por vez.</p>
          <div class="flex flex-wrap justify-center gap-2 mt-6">
            <button v-for="s in sugestoes" :key="s" type="button" class="btn btn-secondary btn-sm font-normal" @click="enviar(s)">{{ s }}</button>
          </div>
        </div>

        <div v-else class="max-w-chat mx-auto px-4 md:px-6 py-6 space-y-6" aria-live="polite" aria-relevant="additions">
          <ChatMessage
            v-for="(m, i) in mensagens"
            :key="i"
            :mensagem="m"
            :ativa="i === mensagens.length - 1 && !enviando"
            :pensando="enviando && i === mensagens.length - 1"
            @escolher="escolher"
          />
        </div>
      </div>

      <!-- Composer -->
      <form class="shrink-0 border-t border-border bg-surface px-4 md:px-6 py-3" @submit.prevent="enviar()">
        <div class="max-w-chat mx-auto flex items-end gap-2">
          <label class="flex-1">
            <span class="sr-only">Mensagem para o {{ tenant.assistantName }}</span>
            <textarea
              ref="caixa"
              v-model="texto"
              rows="1"
              class="input resize-none max-h-40 py-2 leading-5"
              :placeholder="material && !editavel ? 'Este material já saiu do rascunho. Comece uma nova conversa.' : 'Ex.: preciso de colete refletivo GG verde neon'"
              :disabled="enviando"
              @input="ajustarAltura"
              @keydown.enter.exact.prevent="enviar()"
            ></textarea>
          </label>
          <button type="submit" class="btn btn-primary w-9 px-0" :disabled="enviando || !texto.trim()" aria-label="Enviar mensagem">
            <SendHorizontal :size="16" />
          </button>
        </div>
        <p class="max-w-chat mx-auto t-label font-normal text-ink-muted mt-1.5">O {{ tenant.assistantName }} sugere; você revisa. Campos em violeta foram preenchidos pela IA.</p>
      </form>
    </div>

    <!-- Painel do material (abre quando há rascunho) -->
    <aside v-if="material" class="hidden lg:block w-draft shrink-0 border-l border-border bg-bg overflow-y-auto scroll-fino p-4">
      <MaterialCard
        :material="material"
        :editavel="editavel"
        :mostrar-acoes="editavel"
        :ocupado="ocupado"
        @atualizado="material = $event"
        @enviar="enviarAprovacao"
        @descartar="descartar"
        @abrir="$emit('abrir', $event)"
      />
      <p v-if="aviso" class="t-small mt-3" :class="aviso.erro ? 'text-danger' : 'text-success'">{{ aviso.texto }}</p>
      <button v-if="!editavel" type="button" class="btn btn-ghost btn-sm mt-3" @click="$emit('abrir', material.id)">Ver requisição completa</button>
    </aside>
  </div>

  <!-- Card no celular -->
  <button v-if="material" type="button" class="lg:hidden fixed bottom-24 right-4 btn btn-primary shadow-overlay" @click="$emit('abrir', material.id)">
    <Package :size="16" /> Ver rascunho
  </button>
</template>

<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { Package, Plus, SendHorizontal } from 'lucide-vue-next';
import ChatMessage from '../components/ChatMessage.vue';
import HermesAvatar from '../components/HermesAvatar.vue';
import MaterialCard from '../components/MaterialCard.vue';
import { api, conversarComHermes } from '../utils/api.js';
import { tenant } from '../utils/tema.js';

const props = defineProps({ conversaInicial: Number });
defineEmits(['abrir']);

const sugestoes = [
  'Preciso de colete refletivo GG verde neon',
  'Luva de vaqueta tamanho 9, CA 15532',
  'Botina de couro com biqueira de aço número 42',
  'Cimento CP V-ARI saco 50 kg',
];

const conversas = ref([]);
const conversaId = ref(null);
const mensagens = ref([]);
const material = ref(null);
const texto = ref('');
const enviando = ref(false);
const ocupado = ref(false);
const aviso = ref(null);
const rolagem = ref(null);
const caixa = ref(null);

const editavel = computed(() => material.value && ['rascunho', 'devolvida'].includes(material.value.status));

onMounted(async () => {
  await listar();
  if (props.conversaInicial) abrir(props.conversaInicial);
  caixa.value?.focus();
});

async function listar() {
  try { conversas.value = await api('conversas'); } catch { /* */ }
}

async function abrir(id) {
  const c = await api('conversas/' + id);
  conversaId.value = c.id;
  mensagens.value = c.mensagens.map((m) => ({ ...m, ferramentas: (m.ferramentas || []).map((f) => ({ ...f, estado: 'concluido' })) }));
  material.value = c.material;
  aviso.value = null;
  rolarParaFim();
}

function nova() {
  conversaId.value = null;
  mensagens.value = [];
  material.value = null;
  aviso.value = null;
  texto.value = '';
  nextTick(() => caixa.value?.focus());
}

function escolher(op) {
  if (op === 'Enviar para aprovação' && material.value) return enviarAprovacao();
  enviar(op);
}

async function enviar(t) {
  const msg = (t ?? texto.value).trim();
  if (!msg || enviando.value) return;
  texto.value = '';
  ajustarAltura();
  mensagens.value.push({ papel: 'usuario', texto: msg });
  const resposta = { papel: 'hermes', texto: '', ferramentas: [], opcoes: [], erro: '' };
  mensagens.value.push(resposta);
  const r = mensagens.value[mensagens.value.length - 1]; // proxy reativo
  enviando.value = true;
  rolarParaFim();

  try {
    await conversarComHermes({ conversaId: conversaId.value, texto: msg }, (evento, dados) => {
      if (evento === 'conversa') conversaId.value = dados.id;
      else if (evento === 'tool') {
        const f = r.ferramentas.find((x) => x.id === dados.id);
        if (f) f.estado = dados.estado; else r.ferramentas.push({ ...dados });
      } else if (evento === 'delta') r.texto += dados.texto;
      else if (evento === 'opcoes') r.opcoes = dados.opcoes;
      else if (evento === 'rascunho') material.value = dados.material;
      else if (evento === 'erro') r.erro = dados.mensagem;
      rolarParaFim();
    });
  } catch (e) {
    r.erro = e.message;
  } finally {
    enviando.value = false;
    listar();
    nextTick(() => caixa.value?.focus());
  }
}

async function enviarAprovacao() {
  ocupado.value = true;
  aviso.value = null;
  try {
    material.value = await api(`materiais/${material.value.id}/enviar`, { metodo: 'POST' });
    aviso.value = { texto: `Requisição #${material.value.id} enviada para aprovação.` };
    mensagens.value.push({ papel: 'hermes', texto: `Pronto. A requisição **#${material.value.id}** foi para aprovação. Você acompanha em Requisições.`, ferramentas: [], opcoes: [] });
    rolarParaFim();
  } catch (e) {
    aviso.value = { texto: e.message, erro: true };
  } finally {
    ocupado.value = false;
  }
}

async function descartar() {
  if (!confirm('Descartar este rascunho?')) return;
  ocupado.value = true;
  try {
    material.value = await api(`materiais/${material.value.id}/descartar`, { metodo: 'POST', corpo: { motivo: 'Descartado no chat' } });
    aviso.value = { texto: 'Rascunho descartado.' };
  } catch (e) {
    aviso.value = { texto: e.message, erro: true };
  } finally {
    ocupado.value = false;
  }
}

function rolarParaFim() {
  nextTick(() => { if (rolagem.value) rolagem.value.scrollTop = rolagem.value.scrollHeight; });
}
function ajustarAltura() {
  const el = caixa.value;
  if (!el) return;
  el.style.height = 'auto';
  el.style.height = Math.min(el.scrollHeight, 160) + 'px';
}
</script>
