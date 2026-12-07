<template>
  <div v-if="iniciando" class="h-full flex items-center justify-center">
    <span class="w-6 h-6 border-2 border-brand border-t-transparent rounded-full animate-spin" aria-label="Carregando"></span>
  </div>

  <LoginView v-else-if="!sessao.usuario" />

  <div v-else class="h-full flex overflow-hidden">
    <!-- Menu (desktop) -->
    <Sidebar class="hidden md:flex" :ativo="tela" :menus="sessao.usuario.menus" :contadores="contadores" :recolhida="recolhida" @ir="ir" @recolher="recolhida = !recolhida" />

    <!-- Menu (celular) -->
    <div v-if="menuMovel" class="md:hidden fixed inset-0 z-50 flex">
      <div class="absolute inset-0 bg-black/40" @click="menuMovel = false"></div>
      <Sidebar class="relative" :ativo="tela" :menus="sessao.usuario.menus" :contadores="contadores" @ir="ir($event); menuMovel = false" @recolher="menuMovel = false" />
    </div>

    <div class="flex-1 min-w-0 flex flex-col">
      <Topbar :usuario="sessao.usuario" :status="status" @buscar="buscar" @sair="sair" @menu="menuMovel = true" />

      <main class="flex-1 min-h-0" :class="tela === 'chat' ? 'overflow-hidden' : 'overflow-y-auto scroll-fino px-4 md:px-8 py-6 md:py-8'">
        <InicioView v-if="tela === 'inicio'" :usuario="sessao.usuario" @ir="ir" @abrir="abrir" />
        <ChatView v-else-if="tela === 'chat'" :key="chaveChat" @abrir="abrir" />
        <ItensView v-else-if="tela === 'itens'" :busca="busca" :versao="versao" @abrir="abrir" />
        <RequisicoesView v-else-if="tela === 'requisicoes'" :usuario="sessao.usuario" :busca="busca" :versao="versao" @abrir="abrir" @ir="ir" @limpar-busca="busca = ''" />
        <AprovacaoView v-else-if="tela === 'aprovacao'" :usuario="sessao.usuario" :versao="versao" @abrir="abrir" />
        <DicionarioView v-else-if="tela === 'dicionario'" />
        <IntegracaoView v-else-if="tela === 'integracao'" :status="status" :versao="versao" @abrir="abrir" />
        <AdminView v-else-if="tela === 'administracao'" />
      </main>
    </div>

    <MaterialDetalhe v-if="detalheId" :id="detalheId" @fechar="detalheId = null" @mudou="mudou" @abrir="abrir" />
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import Sidebar from './components/Sidebar.vue';
import Topbar from './components/Topbar.vue';
import MaterialDetalhe from './components/MaterialDetalhe.vue';
import LoginView from './views/LoginView.vue';
import InicioView from './views/InicioView.vue';
import ChatView from './views/ChatView.vue';
import ItensView from './views/ItensView.vue';
import RequisicoesView from './views/RequisicoesView.vue';
import AprovacaoView from './views/AprovacaoView.vue';
import DicionarioView from './views/DicionarioView.vue';
import IntegracaoView from './views/IntegracaoView.vue';
import AdminView from './views/AdminView.vue';
import { api, definirToken, sessao } from './utils/api.js';
import { carregarTema } from './utils/tema.js';
import { carregarClasses } from './utils/dicionario.js';
import { watch } from 'vue';

const iniciando = ref(true);
const tela = ref('inicio');
const busca = ref('');
const detalheId = ref(null);
const versao = ref(0);
const recolhida = ref(false);
const menuMovel = ref(false);
const status = ref(null);
const contadores = ref({});
const chaveChat = ref(0);

function telaDoHash() {
  const t = location.hash.replace(/^#\/?/, '');
  return sessao.usuario?.menus.includes(t) ? t : 'inicio';
}

function ir(t) {
  if (t === 'chat' && tela.value === 'chat') chaveChat.value++;
  tela.value = t;
  if (location.hash !== '#/' + t) history.replaceState(null, '', '#/' + t);
}

function abrir(id) { detalheId.value = Number(id); }
function buscar(termo) {
  busca.value = termo.trim();
  if (!['itens', 'requisicoes'].includes(tela.value)) ir('requisicoes');
}
function mudou() { versao.value++; atualizarContadores(); }

async function atualizarContadores() {
  try {
    const r = await api('resumo');
    const u = sessao.usuario;
    contadores.value = {
      aprovacao: r.aguardando_aprovacao,
      requisicoes: (await api('materiais?meus=1&status=devolvida')).length,
    };
  } catch { /* */ }
}

async function aposLogin() {
  await carregarClasses();
  status.value = await api('status');
  atualizarContadores();
  tela.value = telaDoHash();
}

function sair() {
  definirToken('');
  sessao.usuario = null;
  history.replaceState(null, '', '#/');
}

onMounted(async () => {
  await carregarTema();
  if (sessao.token) {
    try { sessao.usuario = (await api('me')).usuario; } catch { definirToken(''); }
  }
  if (sessao.usuario) await aposLogin();
  iniciando.value = false;
  window.addEventListener('hashchange', () => { if (sessao.usuario) tela.value = telaDoHash(); });
});

// Login feito na tela de login
watch(() => sessao.usuario?.id, (novo, antigo) => { if (novo && !antigo && !iniciando.value) aposLogin(); });
</script>
