/**
 * Acesso à API. Funciona na raiz (/) e em subpasta (ex.: /catalogovb/), como no Portal do Funcionário.
 */
import { reactive } from 'vue';

const CHAVE_TOKEN = 'catalogo-token';

export const sessao = reactive({
  token: localStorage.getItem(CHAVE_TOKEN) || '',
  usuario: null,
});

export function apiUrl(endpoint) {
  const limpo = endpoint.replace(/^\//, '');
  let base = window.location.pathname.replace(/[^/]*$/, '');
  if (!base.endsWith('/')) base += '/';
  return base + limpo;
}

export function definirToken(token) {
  sessao.token = token || '';
  if (token) localStorage.setItem(CHAVE_TOKEN, token);
  else localStorage.removeItem(CHAVE_TOKEN);
}

export async function api(endpoint, { metodo = 'GET', corpo } = {}) {
  const resp = await fetch(apiUrl('api/' + endpoint.replace(/^\//, '')), {
    method: metodo,
    headers: {
      'Content-Type': 'application/json',
      ...(sessao.token ? { Authorization: 'Bearer ' + sessao.token } : {}),
    },
    body: corpo !== undefined ? JSON.stringify(corpo) : undefined,
  });
  let dados = null;
  try { dados = await resp.json(); } catch { /* sem corpo */ }
  if (resp.status === 401 && sessao.token) {
    definirToken('');
    sessao.usuario = null;
  }
  if (!resp.ok) {
    const e = new Error(dados?.mensagem || `Erro ${resp.status}`);
    e.status = resp.status;
    throw e;
  }
  return dados;
}

/**
 * Conversa com o Hermes por SSE (POST + leitura do corpo em streaming).
 * aoEvento(evento, dados) recebe: conversa, tool, delta, opcoes, rascunho, fim, erro.
 */
export async function conversarComHermes({ conversaId, texto }, aoEvento) {
  const resp = await fetch(apiUrl('api/hermes/chat'), {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + sessao.token },
    body: JSON.stringify({ conversa_id: conversaId || null, texto }),
  });
  if (!resp.ok || !resp.body) {
    let msg = `Erro ${resp.status}`;
    try { msg = (await resp.json()).mensagem || msg; } catch { /* */ }
    throw new Error(msg);
  }
  const leitor = resp.body.getReader();
  const dec = new TextDecoder();
  let buffer = '';
  for (;;) {
    const { value, done } = await leitor.read();
    if (done) break;
    buffer += dec.decode(value, { stream: true });
    let fim;
    while ((fim = buffer.indexOf('\n\n')) >= 0) {
      const bloco = buffer.slice(0, fim);
      buffer = buffer.slice(fim + 2);
      let evento = 'message';
      let dados = '';
      for (const linha of bloco.split('\n')) {
        if (linha.startsWith('event: ')) evento = linha.slice(7).trim();
        else if (linha.startsWith('data: ')) dados += linha.slice(6);
      }
      if (!dados) continue;
      try { aoEvento(evento, JSON.parse(dados)); } catch (e) { console.error(e); }
    }
  }
}
