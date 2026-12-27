/** Site styling. After changing classes in a view, run: npm run css (and commit public/css/site.css). */
module.exports = {
  content: ['./resources/views/**/*.blade.php', './app/**/*.php', './database/seeders/*.php'],
darkMode: 'class', theme: { extend: {
  colors: {
    ink:   '#1A1A1A',
    body:  '#3F3F3F',
    muted: '#6A6A6A',
    line:  '#E4E0D8',          // warm hairline, not grey
    shell: '#F4F1EA',          // sand, for hovers and quiet panels
    cream: '#FBFAF6',          // page background
    /*
    | The palette, and what each colour is for. Three families, no more:
    | one to act, one to anchor, one to warn. Anything beyond that and
    | nothing reads as important.
    |
    |   brand   actions, active states, the one thing to click
    |   forest  headings, dark bands, the footer's quiet cousin
    |   clay    rare highlights only: badges that must not look clickable
    |
    | brand.on is the text colour on brand backgrounds. White on #16C047
    | is 2.4:1, which fails WCAG AA; this dark green is 9.6:1.
    */
    brand: { DEFAULT: '#16C047', dark: '#12A03B', deep: '#0B6B28', on: '#04280F', wash: '#E7F7EC' },
    forest:{ DEFAULT: '#0E3626', dark: '#092419', soft: '#1C5540', wash: '#E8F0EB' },
    clay:  { DEFAULT: '#C9743A', dark: '#A75A28', wash: '#FBF0E6' },

    /*
    | Money states. Deliberately not green or red: a payment being held is
    | neither good nor bad, and colouring it either way misleads.
    |   vault  money we are holding          gov  money on its way out
    */
    vault: { DEFAULT: '#B45309', wash: '#FBEFD6' },
    gov:   { DEFAULT: '#4338CA', wash: '#E7E5FB' },
    gold:  '#F2A93B',   // ratings only
  },
  fontFamily: { sans: ['Figtree', 'system-ui', 'sans-serif'], display: ['Figtree', 'system-ui', 'sans-serif'] },
  borderRadius: { xl2: '0.75rem' },
  boxShadow: {
    pill: '0 1px 2px rgba(14,54,38,.08), 0 4px 12px rgba(14,54,38,.06)',
    lift: '0 10px 28px rgba(14,54,38,.14)',
    panel: '0 8px 24px rgba(14,54,38,.10)',
    glow: '0 6px 18px rgba(22,192,71,.35)',
  },
} } }
