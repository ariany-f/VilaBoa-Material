<template>
  <!-- Mesmo layout do login do Portal do Funcionário VB (Painel do RH) -->
  <div class="min-h-[100dvh] flex items-stretch sm:items-center justify-center sm:p-6 lg:p-8 bg-white sm:bg-slate-100">
    <div class="w-full sm:max-w-xl lg:max-w-5xl bg-white sm:rounded-2xl lg:rounded-3xl sm:shadow-2xl overflow-hidden flex flex-col lg:flex-row sm:border border-slate-200">
      <!-- Lado institucional: foto dos hexágonos, texto escuro sobre fundo claro -->
      <div
        class="lg:w-1/2 min-h-[260px] lg:min-h-[560px] bg-[#f1efee] bg-cover bg-bottom text-slate-900 p-6 pt-[calc(1.5rem+env(safe-area-inset-top,0px))] sm:p-8 lg:p-12 flex flex-col justify-between"
        :style="{ backgroundImage: `url(${imagemLogin})` }"
      >
        <div class="space-y-6">
          <LogoMarcas :altura="24" :largura-max="130" :gap="14" />
          <span class="inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider border border-[#9c2337] text-[#9c2337] px-3 py-1.5 rounded-full whitespace-nowrap">
            <ShieldCheck :size="12" />
            Área restrita · Suprimentos
          </span>
          <div class="space-y-2">
            <h1 class="text-3xl sm:text-4xl lg:text-5xl font-semibold leading-tight tracking-tight">{{ tenant.productName }}</h1>
            <p class="text-sm sm:text-base text-slate-500">Cadastro de materiais com o {{ tenant.assistantName }}</p>
          </div>
        </div>
      </div>

      <form class="lg:w-1/2 p-6 sm:p-8 lg:p-10 space-y-5 bg-white" @submit.prevent="entrar">
        <div>
          <h2 class="text-xl sm:text-2xl font-semibold text-slate-900 tracking-tight">Entrar no catálogo</h2>
          <p class="text-xs sm:text-sm text-slate-500">Use seu e-mail e senha corporativos</p>
        </div>

        <div v-if="erro" role="alert" class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs flex items-start gap-2">
          <AlertTriangle :size="16" class="shrink-0 mt-0.5" />
          <span class="font-medium">{{ erro }}</span>
        </div>

        <label class="block">
          <span class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">E-mail</span>
          <input v-model="email" type="email" inputmode="email" autocomplete="username" autocapitalize="off" required class="w-full px-4 py-3.5 rounded-2xl bg-slate-50 border border-slate-200 text-slate-900 font-semibold text-base focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#9c2337] focus:border-transparent transition" />
        </label>
        <label class="block">
          <span class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Senha</span>
          <input v-model="senha" type="password" autocomplete="current-password" required class="w-full px-4 py-3.5 rounded-2xl bg-slate-50 border border-slate-200 text-slate-900 font-semibold text-base focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#9c2337] focus:border-transparent transition" />
        </label>

        <button type="submit" :disabled="entrando" class="w-full py-4 px-6 rounded-2xl bg-[#141414] hover:bg-black disabled:opacity-50 active:scale-[0.98] text-white font-bold text-sm tracking-wide shadow-lg shadow-black/20 transition flex items-center justify-center gap-2 cursor-pointer">
          <span v-if="entrando" class="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
          <span>{{ entrando ? 'Entrando...' : 'Entrar no catálogo' }}</span>
          <span v-if="!entrando">→</span>
        </button>

        <!-- Acessos de demonstração (somente enquanto DEMO_ATIVO) -->
        <div v-if="demo.usuarios?.length" class="pt-4 border-t border-slate-100 space-y-2">
          <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Acessos de demonstração</p>
          <button
            v-for="d in demo.usuarios"
            :key="d.email"
            type="button"
            class="w-full text-left p-3 rounded-2xl border border-slate-200/90 hover:border-[#9c2337] bg-slate-50/80 hover:bg-rose-50/40 active:scale-[0.99] transition flex items-center gap-3 cursor-pointer"
            @click="email = d.email; senha = demo.senha"
          >
            <span class="w-9 h-9 rounded-xl bg-white border border-slate-200 flex items-center justify-center font-semibold text-xs text-[#9c2337] shrink-0">{{ d.nome.slice(0, 2).toUpperCase() }}</span>
            <span class="min-w-0">
              <span class="block text-xs font-bold text-slate-800 truncate">{{ d.nome }}</span>
              <span class="block text-[10px] text-slate-400 truncate">{{ d.email }} · {{ PERFIS[d.perfil] }}</span>
            </span>
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { AlertTriangle, ShieldCheck } from 'lucide-vue-next';
import { api, apiUrl, definirToken, sessao } from '../utils/api.js';
import { tenant } from '../utils/tema.js';
import { PERFIS } from '../utils/formato.js';
import LogoMarcas from '../components/LogoMarcas.vue';

const imagemLogin = apiUrl('img/login-rh.webp');
const email = ref('');
const senha = ref('');
const erro = ref('');
const entrando = ref(false);
const demo = ref({});

onMounted(async () => {
  try { demo.value = await api('demo/usuarios'); } catch { /* */ }
});

async function entrar() {
  erro.value = '';
  entrando.value = true;
  try {
    const r = await api('login', { metodo: 'POST', corpo: { email: email.value, senha: senha.value } });
    definirToken(r.token);
    sessao.usuario = r.usuario;
  } catch (ex) {
    erro.value = ex.message;
  } finally {
    entrando.value = false;
  }
}
</script>
