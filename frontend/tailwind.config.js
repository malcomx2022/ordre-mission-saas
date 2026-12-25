/** @type {import('tailwindcss').Config} */
export default {
  content: [
    './index.html',
    './src/**/*.{vue,js,ts,jsx,tsx}',
  ],
  theme: {
    extend: {
      colors: {
        // Couleur de l'organisation : variables posées par src/utils/theme.ts.
        marque: Object.fromEntries([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]
          .map((n) => [n, `rgb(var(--marque-${n}) / <alpha-value>)`])),
        // Accent d'attention, commun à toutes les organisations.
        gold: {
          50: '#FFFBEB',
          100: '#FEF3C7',
          200: '#FDE68A',
          300: '#FCD34D',
          400: '#F59E0B',
          500: '#B45309',
          600: '#92400E',
          700: '#78350F',
        },
        danger: {
          50: '#FEF2F2',
          500: '#EF3340',
          600: '#DC2626',
        },
      },
      fontFamily: {
        display: ['Sora Variable', 'sans-serif'],
        body: ['DM Sans Variable', 'sans-serif'],
      },
    },
  },
  plugins: [],
}
