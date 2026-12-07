import { reactive } from 'vue';
import { api } from './api.js';

export const dicionario = reactive({ classes: [], carregado: false });

export async function carregarClasses() {
  if (dicionario.carregado) return dicionario.classes;
  dicionario.classes = await api('classes');
  dicionario.carregado = true;
  return dicionario.classes;
}

export function classePorId(id) {
  return dicionario.classes.find((c) => Number(c.id) === Number(id)) || null;
}
