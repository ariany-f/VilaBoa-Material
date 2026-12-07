/** @type {import('tailwindcss').Config} */
// Todas as cores vêm das variáveis CSS de src/tokens.css (design system Catálogo VB).
// Nenhum componente usa hex direto: o whitelabel troca só as variáveis brand-*.
const v = (nome) => `var(--${nome})`;

export default {
  darkMode: ['class', '[data-theme="dark"]'],
  content: ['./index.html', './src/**/*.{vue,js}'],
  theme: {
    extend: {
      colors: {
        bg: v('bg'),
        surface: v('surface'),
        'surface-2': v('surface-2'),
        border: v('border'),
        'border-strong': v('border-strong'),
        ink: v('ink'),
        'ink-muted': v('ink-muted'),
        brand: v('brand'),
        'brand-on': v('brand-on'),
        'brand-soft': v('brand-soft'),
        'brand-ink': v('brand-ink'),
        'brand-deep': v('brand-deep'),
        action: v('action'),
        'action-on': v('action-on'),
        topbar: v('topbar'),
        'topbar-ink': v('topbar-ink'),
        accent: v('accent'),
        'accent-on': v('accent-on'),
        'accent-soft': v('accent-soft'),
        'accent-ink': v('accent-ink'),
        success: v('success'),
        'success-soft': v('success-soft'),
        warning: v('warning'),
        'warning-soft': v('warning-soft'),
        danger: v('danger'),
        'danger-soft': v('danger-soft'),
        info: v('info'),
        'info-soft': v('info-soft'),
        'chart-done': v('chart-done'),
        'chart-pending': v('chart-pending'),
        focus: v('focus'),
      },
      fontFamily: {
        sans: ['"Plus Jakarta Sans"', 'system-ui', '-apple-system', '"Segoe UI"', 'sans-serif'],
        mono: ['"IBM Plex Mono"', 'ui-monospace', 'SFMono-Regular', 'Consolas', 'monospace'],
      },
      borderRadius: {
        sm: '6px',
        md: '8px',
        lg: '12px',
        xl: '16px',
      },
      boxShadow: {
        sm: v('shadow-sm'),
        overlay: v('shadow-overlay'),
      },
      width: {
        sidebar: '232px',
        'sidebar-collapsed': '64px',
        draft: '440px',
      },
      height: { header: '56px' },
      maxWidth: { content: '1120px', chat: '720px' },
    },
  },
  plugins: [],
};
