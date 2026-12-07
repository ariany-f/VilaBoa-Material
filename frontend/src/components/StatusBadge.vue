<template>
  <!-- Badge sempre com ponto + texto; nunca só cor -->
  <span class="inline-flex items-center gap-1.5 h-6 px-2 rounded-sm t-label font-sans whitespace-nowrap" :class="info.cls">
    <span class="w-1.5 h-1.5 rounded-full bg-current shrink-0" aria-hidden="true"></span>
    {{ info.rotulo }}
    <span v-if="codigo" class="t-code-small ml-0.5">{{ codigo }}</span>
  </span>
</template>

<script setup>
import { computed } from 'vue';
import { STATUS, SELOS_NCM } from '../utils/formato.js';

const props = defineProps({
  status: { type: String, default: null },
  selo: { type: String, default: null },
  codigo: { type: String, default: null },
  sufixo: { type: String, default: null },
});

const info = computed(() => {
  if (props.selo) {
    const s = SELOS_NCM[props.selo] || SELOS_NCM.revisao_obrigatoria;
    return { ...s, rotulo: s.rotulo + (props.sufixo ? ` · ${props.sufixo}` : '') };
  }
  return STATUS[props.status] || STATUS.rascunho;
});
</script>
