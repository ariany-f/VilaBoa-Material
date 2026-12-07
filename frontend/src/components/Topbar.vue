<template>
  <header class="h-header bg-topbar text-topbar-ink flex items-center gap-3 px-4 md:px-6 shrink-0">
    <button type="button" class="md:hidden w-9 h-9 inline-flex items-center justify-center rounded-md hover:bg-white/10" aria-label="Abrir menu" @click="$emit('menu')">
      <Menu :size="20" />
    </button>

    <form class="flex-1 max-w-[480px]" role="search" @submit.prevent="$emit('buscar', termo)">
      <label class="relative block">
        <span class="sr-only">Buscar materiais</span>
        <Search :size="16" class="absolute left-3 top-1/2 -translate-y-1/2 text-[#62626b]" aria-hidden="true" />
        <input
          v-model="termo"
          type="search"
          class="w-full h-9 rounded-md bg-white text-[#18181b] pl-9 pr-3 placeholder:text-[#62626b] outline-none"
          placeholder="Buscar por descrição, código ERP ou NCM"
        />
      </label>
    </form>

    <div class="ml-auto flex items-center gap-1">
      <span class="hidden lg:inline-flex items-center gap-1.5 h-7 px-2 rounded-sm t-label bg-white/10" :title="status?.modelo || ''">
        <span class="w-1.5 h-1.5 rounded-full" :class="status?.hermes && status.hermes !== 'mock' ? 'bg-[#a78bfa]' : 'bg-white/60'"></span>
        {{ tenant.assistantName }} · {{ { remoto: 'VPS', anthropic: 'Claude' }[status?.hermes] || 'modo local' }}
      </span>
      <button type="button" class="w-9 h-9 inline-flex items-center justify-center rounded-md hover:bg-white/10" :aria-label="tenant.modo === 'dark' ? 'Usar tema claro' : 'Usar tema escuro'" @click="alternarModo">
        <Sun v-if="tenant.modo === 'dark'" :size="18" />
        <Moon v-else :size="18" />
      </button>

      <div class="relative">
        <button type="button" class="flex items-center gap-2 h-9 pl-1 pr-2 rounded-md hover:bg-white/10" :aria-expanded="aberto" @click="aberto = !aberto">
          <span class="w-7 h-7 rounded-full bg-brand text-brand-on inline-flex items-center justify-center t-label font-semibold">{{ iniciais(usuario.nome) }}</span>
          <span class="hidden sm:block text-left leading-tight">
            <span class="block t-small font-medium">{{ usuario.nome }}</span>
            <span class="block text-[11px] text-white/60">{{ PERFIS[usuario.perfil] }}</span>
          </span>
          <ChevronDown :size="14" class="text-white/60" />
        </button>
        <div v-if="aberto" class="absolute right-0 mt-2 w-60 card shadow-overlay text-ink z-40 p-1" @mouseleave="aberto = false">
          <div class="px-3 py-2 border-b border-border mb-1">
            <div class="font-medium">{{ usuario.nome }}</div>
            <div class="t-small text-ink-muted">{{ usuario.email }}</div>
            <div class="t-small text-ink-muted">{{ usuario.setor }}</div>
          </div>
          <button type="button" class="w-full h-9 flex items-center gap-2 px-3 rounded-md hover:bg-surface-2" @click="$emit('sair')">
            <LogOut :size="16" /> Sair
          </button>
        </div>
      </div>
    </div>
  </header>
</template>

<script setup>
import { ref } from 'vue';
import { ChevronDown, LogOut, Menu, Moon, Search, Sun } from 'lucide-vue-next';
import { alternarModo, tenant } from '../utils/tema.js';
import { iniciais, PERFIS } from '../utils/formato.js';

defineProps({ usuario: { type: Object, required: true }, status: Object });
defineEmits(['buscar', 'sair', 'menu']);
const termo = ref('');
const aberto = ref(false);
</script>
