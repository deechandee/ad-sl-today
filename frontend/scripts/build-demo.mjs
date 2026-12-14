// Builds the static portfolio demo into frontend/dist-demo (for GitHub Pages).
// Usage: npm run build:demo   (DEMO_BASE overrides the URL sub-path)
import { execFileSync } from 'node:child_process';
import { copyFileSync, cpSync, writeFileSync } from 'node:fs';

const base = process.env.DEMO_BASE || '/ad-sl-today/';
const out = 'dist-demo';

execFileSync('npx', ['vite', 'build', `--base=${base}`, '--outDir', out, '--emptyOutDir'], {
  stdio: 'inherit',
  env: {
    ...process.env,
    VITE_DEMO: 'true',
    VITE_API_BASE_URL: '/api/v1',
    VITE_SERVER_ORIGIN: base.replace(/\/$/, ''),
    VITE_IMAGES_FIELD: 'images',
  },
});

cpSync('../hostinger/demo-images', `${out}/uploads/ads`, { recursive: true });
// GitHub Pages serves 404.html for deep links, which lets the router handle them.
copyFileSync(`${out}/index.html`, `${out}/404.html`);
writeFileSync(`${out}/.nojekyll`, '');
