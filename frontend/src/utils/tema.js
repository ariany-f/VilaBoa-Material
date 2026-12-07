/**
 * Whitelabel: busca o tema do cliente e escreve as cinco variáveis brand-* em <style id="tenant-theme">.
 * Também guarda nome do produto, do assistente e logos.
 */
import { reactive } from 'vue';
import { api } from './api.js';

export const tenant = reactive({
  productName: 'Catálogo VB',
  assistantName: 'Hermes',
  empresa: 'Vila Boa Construções e Serviços',
  marcas: [],
  logo: { light: 'img/logo-vilaboa-horizontal-v2.png', dark: 'img/logo-vilaboa-white.png', mark: 'img/favicon.jpg' },
  modo: document.documentElement.getAttribute('data-theme') || 'light',
});

export async function carregarTema() {
  try {
    const t = await api('tenant/theme');
    Object.assign(tenant, { productName: t.productName, assistantName: t.assistantName, empresa: t.empresa, logo: t.logo, marcas: t.marcas || [] });
    const css = (vars) => Object.entries(vars).map(([k, v]) => `--${k}: ${v};`).join(' ');
    let el = document.getElementById('tenant-theme');
    if (!el) { el = document.createElement('style'); el.id = 'tenant-theme'; document.head.appendChild(el); }
    el.textContent = `:root, [data-theme="light"] { ${css(t.colors.light)} } [data-theme="dark"] { ${css(t.colors.dark)} }`;
    document.title = `${t.productName} | ${t.empresa}`;
  } catch { /* mantém o tema padrão */ }
}

export function alternarModo() {
  tenant.modo = tenant.modo === 'dark' ? 'light' : 'dark';
  document.documentElement.setAttribute('data-theme', tenant.modo);
  try { localStorage.setItem('catalogo-tema', tenant.modo); } catch { /* */ }
}
