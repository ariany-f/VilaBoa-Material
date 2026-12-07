export const STATUS = {
  rascunho: { rotulo: 'Rascunho', cls: 'bg-surface-2 text-ink-muted' },
  em_aprovacao: { rotulo: 'Em aprovação', cls: 'bg-info-soft text-info' },
  devolvida: { rotulo: 'Devolvida', cls: 'bg-warning-soft text-warning' },
  aprovada: { rotulo: 'Aprovada', cls: 'bg-success-soft text-success' },
  descartada: { rotulo: 'Descartada', cls: 'bg-surface-2 text-ink-muted line-through' },
  enviado_rm: { rotulo: 'Enviado ao RM', cls: 'bg-success-soft text-success' },
  erro_integracao: { rotulo: 'Erro RM/uMov', cls: 'bg-danger-soft text-danger' },
};

export const SELOS_NCM = {
  automatico: { rotulo: 'NCM automático', cls: 'bg-success-soft text-success' },
  revisar: { rotulo: 'Sugerido · revisar', cls: 'bg-warning-soft text-warning' },
  revisao_obrigatoria: { rotulo: 'Revisão obrigatória', cls: 'bg-danger-soft text-danger' },
  manual: { rotulo: 'Manual', cls: 'bg-surface-2 text-ink-muted' },
  extinto: { rotulo: 'NCM extinto', cls: 'bg-danger-soft text-danger' },
};

export const PERFIS = {
  consulta: 'Consulta',
  cadastro: 'Cadastro de Material',
  aprovacao: 'Aprovação',
};

/** "há 2 dias" para listas */
export function relativo(iso) {
  if (!iso) return '';
  const seg = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
  if (seg < 60) return 'agora';
  const min = Math.round(seg / 60);
  if (min < 60) return `há ${min} min`;
  const h = Math.round(min / 60);
  if (h < 24) return `há ${h} h`;
  const d = Math.round(h / 24);
  if (d < 30) return d === 1 ? 'ontem' : `há ${d} dias`;
  const m = Math.round(d / 30);
  return m === 1 ? 'há 1 mês' : `há ${m} meses`;
}

/** "02/12/2026 17:28" para detalhe */
export function absoluto(iso) {
  if (!iso) return '';
  const d = new Date(iso);
  const p = (n) => String(n).padStart(2, '0');
  return `${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()} ${p(d.getHours())}:${p(d.getMinutes())}`;
}

export function iniciais(nome = '') {
  const partes = nome.trim().split(/\s+/);
  return ((partes[0]?.[0] || '') + (partes.length > 1 ? partes[partes.length - 1][0] : '')).toUpperCase();
}

/** Markdown mínimo do Hermes: **negrito** e quebras de linha. Escapa HTML antes. */
export function textoHermes(t = '') {
  return t
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
    .replace(/\n/g, '<br>');
}
