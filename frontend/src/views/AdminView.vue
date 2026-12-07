<template>
  <div class="max-w-content mx-auto space-y-6">
    <PageHeader titulo="Administração" subtitulo="Usuários, perfis e tema do cliente (whitelabel)." eyebrow="Sistema" />

    <section class="card overflow-hidden">
      <header class="px-4 h-12 flex items-center border-b border-border"><h2 class="t-h2 text-[15px]">Usuários</h2></header>
      <table class="tabela">
        <thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Setor</th><th>Menus</th></tr></thead>
        <tbody>
          <tr v-for="u in usuarios" :key="u.id" class="cursor-default">
            <td class="font-medium">
              <span class="inline-flex items-center gap-2">
                <span class="w-7 h-7 rounded-full bg-brand-soft text-brand-ink inline-flex items-center justify-center t-label font-semibold">{{ iniciais(u.nome) }}</span>{{ u.nome }}
              </span>
            </td>
            <td class="t-small">{{ u.email }}</td>
            <td>{{ PERFIS[u.perfil] }}</td>
            <td class="t-small text-ink-muted">{{ u.setor }}</td>
            <td class="t-small text-ink-muted">{{ u.menus.length }} telas</td>
          </tr>
        </tbody>
      </table>
    </section>

    <section class="card p-4">
      <h2 class="t-h2 text-[15px]">Tema do cliente</h2>
      <p class="t-small text-ink-muted mt-1 mb-4">Arquivo <span class="t-code-small">backend/data/tenant.json</span>. O tema troca só a identidade (cor da marca, logo, nomes). Estrutura, tipografia e cores de estado são fixas.</p>
      <dl class="grid sm:grid-cols-3 gap-4 mb-4">
        <div><dt class="t-label text-ink-muted">Produto</dt><dd class="font-medium">{{ tenant.productName }}</dd></div>
        <div><dt class="t-label text-ink-muted">Assistente</dt><dd class="font-medium">{{ tenant.assistantName }}</dd></div>
        <div><dt class="t-label text-ink-muted">Empresa</dt><dd class="font-medium">{{ tenant.empresa }}</dd></div>
      </dl>
      <div class="flex flex-wrap gap-3">
        <div v-for="t in tokensBrand" :key="t" class="flex items-center gap-2">
          <span class="w-8 h-8 rounded-md border border-border" :style="{ background: `var(--${t})` }"></span>
          <span class="t-code-small">{{ t }}</span>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import PageHeader from '../components/PageHeader.vue';
import { api } from '../utils/api.js';
import { iniciais, PERFIS } from '../utils/formato.js';
import { tenant } from '../utils/tema.js';

const usuarios = ref([]);
const tokensBrand = ['brand', 'brand-on', 'brand-soft', 'brand-ink', 'brand-deep', 'accent', 'action'];
onMounted(async () => { usuarios.value = await api('usuarios'); });
</script>
