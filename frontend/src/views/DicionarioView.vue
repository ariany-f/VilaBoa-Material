<template>
  <div class="max-w-content mx-auto">
    <PageHeader titulo="Dicionário" subtitulo="Classes de material, atributos e abreviações usadas na descrição padrão RM." eyebrow="Gestão" />

    <div class="grid lg:grid-cols-[280px_1fr] gap-4">
      <nav class="card p-2 h-fit" aria-label="Classes">
        <template v-for="(classes, grupo) in porGrupo" :key="grupo">
          <div class="eyebrow text-ink-muted px-2 pt-2 pb-1">{{ grupo }}</div>
          <button
            v-for="c in classes"
            :key="c.id"
            type="button"
            class="w-full text-left px-2 py-1.5 rounded-md"
            :class="sel?.id === c.id ? 'bg-brand-soft text-brand-ink font-medium' : 'hover:bg-surface-2'"
            @click="selId = c.id"
          >
            {{ c.nome }}
            <div class="t-label font-normal text-ink-muted">{{ c.subgrupo }}</div>
          </button>
        </template>
      </nav>

      <section v-if="sel" class="card">
        <header class="p-4 border-b border-border">
          <div class="eyebrow text-brand-ink">{{ sel.grupo }} › {{ sel.subgrupo }}</div>
          <h2 class="t-h2 mt-0.5">{{ sel.nome }}</h2>
          <div class="flex flex-wrap gap-4 t-small text-ink-muted mt-2">
            <span>Prefixo <span class="t-code-small text-ink">{{ sel.prefixo }}</span></span>
            <span>Unidade <span class="t-code-small text-ink">{{ sel.unidade }}</span></span>
            <span>Palavras-chave: {{ sel.palavras_chave.join(', ') }}</span>
          </div>
        </header>
        <div class="overflow-x-auto scroll-fino">
          <table class="tabela">
            <thead><tr><th class="w-10">Ord.</th><th>Atributo</th><th>Obrigatório</th><th>Opções (abreviação)</th><th>Sugestão da IA</th></tr></thead>
            <tbody>
              <tr v-for="a in sel.atributos" :key="a.chave" class="cursor-default">
                <td class="t-code-small text-ink-muted">{{ a.ordem }}</td>
                <td class="font-medium">{{ a.nome }} <span class="t-code-small text-ink-muted">{{ a.chave }}</span></td>
                <td>{{ a.obrigatorio ? 'Sim' : 'Não' }}</td>
                <td class="py-2">
                  <span v-if="a.livre" class="t-small text-ink-muted">Texto livre{{ a.abrev_prefixo ? ` (prefixo ${a.abrev_prefixo})` : '' }}</span>
                  <div v-else class="flex flex-wrap gap-1">
                    <span v-for="o in a.opcoes" :key="o[0]" class="inline-flex items-center gap-1 h-6 px-2 rounded-sm bg-surface-2 t-small">{{ o[0] }} <span class="t-code-small text-ink-muted">{{ o[1] }}</span></span>
                  </div>
                </td>
                <td>
                  <span v-if="a.sugestao_ia" class="inline-flex h-6 px-2 items-center rounded-sm bg-accent-soft text-accent-ink t-small">{{ a.sugestao_ia }}</span>
                  <span v-else class="text-ink-muted">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="p-4 border-t border-border">
          <h3 class="t-label text-ink-muted mb-2">Regras de NCM</h3>
          <ul class="space-y-1.5 t-small">
            <li v-for="(r, i) in sel.ncm_regras" :key="i" class="flex flex-wrap gap-2">
              <span class="t-code-small font-medium">{{ r.ncm }}</span>
              <span class="text-ink-muted">quando {{ Object.keys(r.quando).length ? Object.entries(r.quando).map(([k, v]) => `${k} = ${v}`).join(' e ') : 'qualquer valor' }} · confiança {{ Math.round(r.confianca * 100) }}%</span>
            </li>
          </ul>
        </div>
      </section>
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import PageHeader from '../components/PageHeader.vue';
import { dicionario } from '../utils/dicionario.js';

const selId = ref(null);
const sel = computed(() => dicionario.classes.find((c) => c.id === selId.value) || dicionario.classes[0]);
const porGrupo = computed(() => {
  const g = {};
  for (const c of dicionario.classes) (g[c.grupo] ||= []).push(c);
  return g;
});
</script>
