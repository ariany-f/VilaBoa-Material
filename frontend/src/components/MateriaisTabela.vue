<template>
  <div class="card overflow-hidden">
    <div class="overflow-x-auto scroll-fino">
      <table class="tabela min-w-[760px]">
        <thead>
          <tr>
            <th v-if="modo === 'itens'" class="w-24">Código ERP</th>
            <th v-else class="w-16">#</th>
            <th>Descrição curta</th>
            <th>Classe</th>
            <th v-if="modo !== 'itens'">Solicitante</th>
            <th class="w-[190px]">NCM</th>
            <th v-if="modo === 'itens'" class="w-14">Un.</th>
            <th v-else class="w-[150px]">Situação</th>
            <th class="w-28">{{ modo === 'itens' ? 'Enviado' : 'Atualizado' }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in materiais" :key="m.id" tabindex="0" @click="$emit('abrir', m.id)" @keydown.enter="$emit('abrir', m.id)">
            <td class="t-code-small" :class="modo === 'itens' ? 'font-medium text-ink' : 'text-ink-muted'">{{ modo === 'itens' ? m.codigo_erp : m.id }}</td>
            <td class="t-code max-w-[300px] truncate">{{ m.descricao_curta || '—' }}</td>
            <td class="t-small">
              <div class="truncate max-w-[180px]">{{ m.classe_nome }}</div>
              <div class="text-ink-muted text-[12px] truncate max-w-[180px]">{{ m.classe_caminho }}</div>
            </td>
            <td v-if="modo !== 'itens'" class="t-small truncate max-w-[130px]">{{ m.solicitante.nome.split(' ')[0] }} {{ m.solicitante.nome.split(' ').slice(-1)[0] }}</td>
            <td>
              <div class="flex items-center gap-2">
                <span class="t-code-small">{{ m.ncm?.ncm || '—' }}</span>
                <StatusBadge v-if="m.ncm && m.ncm.selo !== 'automatico' && m.ncm.selo !== 'manual'" :selo="m.ncm.selo" />
              </div>
            </td>
            <td v-if="modo === 'itens'" class="t-code-small">{{ m.unidade }}</td>
            <td v-else><StatusBadge :status="m.status" :codigo="m.status === 'enviado_rm' ? m.codigo_erp : null" /></td>
            <td class="t-small text-ink-muted whitespace-nowrap" :title="absoluto(modo === 'itens' ? m.enviado_em : m.atualizado_em)">{{ relativo(modo === 'itens' ? m.enviado_em : m.atualizado_em) }}</td>
          </tr>
          <tr v-if="!materiais.length" class="hover:bg-transparent cursor-default">
            <td :colspan="7" class="text-center t-small text-ink-muted !h-24">{{ vazio }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<script setup>
import StatusBadge from './StatusBadge.vue';
import { absoluto, relativo } from '../utils/formato.js';

defineProps({
  materiais: { type: Array, default: () => [] },
  modo: { type: String, default: 'requisicoes' },
  vazio: { type: String, default: 'Nada por aqui.' },
});
defineEmits(['abrir']);
</script>
