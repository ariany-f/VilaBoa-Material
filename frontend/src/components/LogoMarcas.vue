<template>
  <!-- Logo combinada das empresas do tenant (ex.: Vila Boa + Mondego), separadas por um divisor.
       Marca sem arquivo de logo aparece só com o nome, até o arquivo ser enviado em backend/public/img. -->
  <span class="inline-flex items-center min-w-0" :style="{ gap: gap + 'px' }" :aria-label="marcas.map((m) => m.nome).join(' e ')" role="img">
    <template v-for="(m, i) in marcas" :key="m.nome">
      <span v-if="i > 0" class="w-px self-stretch shrink-0" :class="claro ? 'bg-white/40' : 'bg-border'" aria-hidden="true"></span>
      <img
        v-if="arquivo(m)"
        :src="arquivo(m)"
        alt=""
        class="w-auto object-contain shrink-0"
        :style="{ height: altura + 'px', maxWidth: larguraMax + 'px' }"
      />
      <span
        v-else
        class="font-bold uppercase tracking-[0.08em] whitespace-nowrap shrink-0"
        :class="claro ? 'text-white' : 'text-ink'"
        :style="{ fontSize: Math.round(altura * 0.62) + 'px', lineHeight: altura + 'px' }"
      >{{ m.nome }}</span>
    </template>
  </span>
</template>

<script setup>
import { computed } from 'vue';
import { tenant } from '../utils/tema.js';

const props = defineProps({
  altura: { type: Number, default: 20 },
  larguraMax: { type: Number, default: 110 },
  gap: { type: Number, default: 10 },
  /** true sobre fundo escuro: usa a versão dark do logo */
  claro: { type: Boolean, default: false },
});

const marcas = computed(() => tenant.marcas?.length ? tenant.marcas : [{ nome: tenant.empresa, light: tenant.logo.light, dark: tenant.logo.dark }]);
const arquivo = (m) => ((props.claro || tenant.modo === 'dark') ? m.dark : m.light) || m.light || null;
</script>
