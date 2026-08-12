/** Tailwind theme mapped to the design tokens (src/assets/tokens.css). */
export default {
  content: ['./index.html', './src/**/*.{vue,js}'],
  theme: {
    extend: {
      colors: {
        primary: {
          900: 'var(--color-primary-900)',
          700: 'var(--color-primary-700)',
          500: 'var(--color-primary-500)',
          100: 'var(--color-primary-100)',
          50:  'var(--color-primary-050)',
        },
        secondary: { 500: 'var(--color-secondary-500)', 100: 'var(--color-secondary-100)' },
        ink:  { 900: 'var(--color-ink-900)', 700: 'var(--color-ink-700)', 500: 'var(--color-ink-500)', 300: 'var(--color-ink-300)' },
        line: { 200: 'var(--color-line-200)' },
        surface: { 100: 'var(--color-surface-100)', 50: 'var(--color-surface-050)' },
        success: 'var(--color-success-600)',
        warning: 'var(--color-warning-600)',
        danger:  'var(--color-danger-600)',
        info:    'var(--color-info-600)',
      },
      fontFamily: {
        display: 'var(--font-display)',
        body: 'var(--font-body)',
      },
      fontSize: {
        display: ['var(--text-display)', { lineHeight: 'var(--lh-display)' }],
        h1: ['var(--text-h1)', { lineHeight: 'var(--lh-h1)' }],
        h2: ['var(--text-h2)', { lineHeight: 'var(--lh-h2)' }],
        h3: ['var(--text-h3)', { lineHeight: 'var(--lh-h3)' }],
        h4: ['var(--text-h4)', { lineHeight: 'var(--lh-h4)' }],
        'body-lg': ['var(--text-body-lg)', { lineHeight: 'var(--lh-body-lg)' }],
        'body-sm': ['var(--text-body-sm)', { lineHeight: 'var(--lh-body-sm)' }],
      },
      borderRadius: {
        sm: 'var(--radius-sm)', md: 'var(--radius-md)', lg: 'var(--radius-lg)',
        xl: 'var(--radius-xl)', pill: 'var(--radius-pill)',
      },
      boxShadow: {
        1: 'var(--elevation-1)', 2: 'var(--elevation-2)', 3: 'var(--elevation-3)',
      },
    },
  },
  plugins: [],
}
