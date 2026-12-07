<template>
  <!-- Monograma "H" em accent: a identidade do Hermes. Nunca robô ou rosto. -->
  <span
    class="inline-flex items-center justify-center rounded-full bg-accent text-accent-on font-bold shrink-0 select-none"
    :style="{ width: tamanho + 'px', height: tamanho + 'px', fontSize: Math.round(tamanho * 0.45) + 'px' }"
    aria-hidden="true"
  >{{ (tenant.assistantName || 'H')[0] }}</span>
</template>

<script setup>
import { tenant } from '../utils/tema.js';
defineProps({ tamanho: { type: Number, default: 28 } });
</script>
