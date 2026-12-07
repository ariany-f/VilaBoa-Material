<template>
  <aside
    class="flex flex-col h-full bg-surface border-r border-border shrink-0 transition-[width] duration-200"
    :class="recolhida ? 'w-sidebar-collapsed' : 'w-sidebar'"
    aria-label="Menu principal"
  >
    <!-- Logotipo + rótulo do produto -->
    <div class="h-header px-4 flex items-center border-b border-border shrink-0">
      <div v-if="!recolhida" class="min-w-0 flex flex-col gap-1">
        <LogoMarcas :altura="16" :largura-max="92" :gap="8" />
        <span class="eyebrow text-brand-ink whitespace-nowrap leading-3">{{ rotuloProduto }}</span>
      </div>
      <img v-else :src="tenant.logo.mark" :alt="tenant.empresa" class="w-8 h-8 rounded-md mx-auto object-cover" />
    </div>

    <nav class="flex-1 overflow-y-auto scroll-fino py-4 px-3 space-y-5">
      <div v-for="g in gruposVisiveis" :key="g.rotulo">
        <div v-if="!recolhida" class="eyebrow text-ink-muted px-3 mb-1.5">{{ g.rotulo }}</div>
        <ul class="space-y-0.5">
          <li v-for="item in g.itens" :key="item.id">
            <button
              type="button"
              class="w-full h-9 flex items-center gap-3 rounded-md px-3 font-medium transition-colors"
              :class="ativo === item.id ? 'bg-brand-soft text-brand-ink' : 'text-ink hover:bg-surface-2'"
              :aria-current="ativo === item.id ? 'page' : undefined"
              :title="recolhida ? item.rotulo : ''"
              @click="$emit('ir', item.id)"
            >
              <component :is="item.icone" :size="20" :stroke-width="1.75" class="shrink-0" :class="ativo === item.id ? '' : 'text-ink-muted'" />
              <span v-if="!recolhida" class="flex-1 text-left truncate">{{ item.rotulo }}</span>
              <span v-if="!recolhida && contadores[item.id]" class="contador bg-brand text-brand-on">{{ contadores[item.id] }}</span>
            </button>
          </li>
        </ul>
      </div>
    </nav>

    <div class="p-3 border-t border-border">
      <button type="button" class="w-full h-9 flex items-center gap-3 rounded-md px-3 text-ink-muted hover:bg-surface-2" @click="$emit('recolher')" :aria-label="recolhida ? 'Expandir menu' : 'Recolher menu'">
        <PanelLeftClose v-if="!recolhida" :size="20" :stroke-width="1.75" />
        <PanelLeftOpen v-else :size="20" :stroke-width="1.75" />
        <span v-if="!recolhida" class="t-small">Recolher menu</span>
      </button>
    </div>
  </aside>
</template>

<script setup>
import { computed } from 'vue';
import {
  BookOpen, CheckCheck, ClipboardList, LayoutDashboard, MessageSquare, Package, PanelLeftClose, PanelLeftOpen, RefreshCw, Users,
} from 'lucide-vue-next';
import { tenant } from '../utils/tema.js';
import LogoMarcas from './LogoMarcas.vue';

const props = defineProps({
  ativo: String,
  menus: { type: Array, default: () => [] },
  contadores: { type: Object, default: () => ({}) },
  recolhida: Boolean,
});
defineEmits(['ir', 'recolher']);

const rotuloProduto = computed(() => (tenant.productName || '').replace(/\s*VB$/i, '') || 'Catálogo');

const grupos = computed(() => [
  {
    rotulo: 'Cadastro',
    itens: [
      { id: 'inicio', rotulo: 'Início', icone: LayoutDashboard },
      { id: 'chat', rotulo: `Chat com ${tenant.assistantName}`, icone: MessageSquare },
      { id: 'itens', rotulo: 'Itens', icone: Package },
      { id: 'requisicoes', rotulo: 'Requisições', icone: ClipboardList },
    ],
  },
  {
    rotulo: 'Gestão',
    itens: [
      { id: 'aprovacao', rotulo: 'Aprovação', icone: CheckCheck },
      { id: 'dicionario', rotulo: 'Dicionário', icone: BookOpen },
    ],
  },
  {
    rotulo: 'Sistema',
    itens: [
      { id: 'integracao', rotulo: 'Integração', icone: RefreshCw },
      { id: 'administracao', rotulo: 'Administração', icone: Users },
    ],
  },
]);

const gruposVisiveis = computed(() =>
  grupos.value
    .map((g) => ({ ...g, itens: g.itens.filter((i) => props.menus.includes(i.id)) }))
    .filter((g) => g.itens.length)
);
</script>
