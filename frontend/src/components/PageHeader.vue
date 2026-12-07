<template>
  <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
    <div>
      <div v-if="eyebrow" class="eyebrow text-brand-ink mb-1">{{ eyebrow }}</div>
      <h1 class="t-h1">{{ titulo }}</h1>
      <p v-if="subtitulo" class="t-small text-ink-muted mt-0.5">{{ subtitulo }}</p>
    </div>
    <div class="flex flex-wrap gap-2"><slot /></div>
  </div>
</template>

<script setup>
defineProps({ titulo: String, subtitulo: String, eyebrow: String });
</script>
