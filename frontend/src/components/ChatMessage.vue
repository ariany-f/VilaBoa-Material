<template>
  <!-- Usuário: balão surface-2 à direita -->
  <div v-if="mensagem.papel === 'usuario'" class="flex justify-end">
    <div class="max-w-[80%] bg-surface-2 rounded-lg rounded-br-sm px-4 py-2.5 whitespace-pre-wrap break-words">{{ mensagem.texto }}</div>
  </div>

  <!-- Hermes: monograma, sem balão -->
  <div v-else class="flex gap-3">
    <HermesAvatar :tamanho="28" class="mt-0.5" />
    <div class="min-w-0 flex-1 space-y-2">
      <div class="t-label text-ink-muted">{{ tenant.assistantName }}</div>

      <!-- Chips de progresso de ferramenta -->
      <div v-if="mensagem.ferramentas?.length" class="flex flex-wrap gap-1.5">
        <span
          v-for="f in mensagem.ferramentas"
          :key="f.id || f.nome"
          class="inline-flex items-center gap-1 h-6 px-2 rounded-sm bg-accent-soft text-accent-ink t-label"
        >
          <Check v-if="f.estado !== 'executando'" :size="12" :stroke-width="2.25" aria-hidden="true" />
          <span v-else class="w-2.5 h-2.5 border-[1.5px] border-current border-t-transparent rounded-full animate-spin" aria-hidden="true"></span>
          {{ f.rotulo }}{{ f.estado === 'executando' ? '…' : '' }}
        </span>
      </div>

      <div v-if="mensagem.texto" class="leading-5 break-words" v-html="textoHermes(mensagem.texto)"></div>
      <div v-else-if="pensando" class="pensando flex gap-1 h-5 items-center text-accent" aria-label="Pensando">
        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
      </div>

      <p v-if="mensagem.erro" class="t-small text-danger">{{ mensagem.erro }}</p>

      <!-- Perguntas de escolha viram botões -->
      <div v-if="mensagem.opcoes?.length && ativa" class="flex flex-wrap gap-2 pt-1">
        <button
          v-for="op in mensagem.opcoes"
          :key="op"
          type="button"
          class="btn btn-sm"
          :class="op === 'Enviar para aprovação' ? 'btn-primary' : 'btn-secondary'"
          @click="$emit('escolher', op)"
        >{{ op }}</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { Check } from 'lucide-vue-next';
import HermesAvatar from './HermesAvatar.vue';
import { textoHermes } from '../utils/formato.js';
import { tenant } from '../utils/tema.js';

defineProps({
  mensagem: { type: Object, required: true },
  ativa: { type: Boolean, default: false },
  pensando: { type: Boolean, default: false },
});
defineEmits(['escolher']);
</script>
