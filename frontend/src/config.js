// Central place for env-driven config so the rest of the app never reads
// import.meta.env directly.
export const API_BASE_URL = import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:5001/api/v1';

// Server origin (no /api/v1) — ad images come back from the API as relative
// paths like "/uploads/ads/<file>.jpg" and need this prefix to render.
// `??` (not `||`) so a same-domain deployment can set this to an empty string.
export const SERVER_ORIGIN = import.meta.env.VITE_SERVER_ORIGIN ?? 'http://localhost:5001';

// Multipart field name for ad images. The Node/multer backend wants `images`;
// the PHP backend only collects repeated files when the name ends in `[]`.
export const IMAGES_FIELD = import.meta.env.VITE_IMAGES_FIELD || 'images';

// WhatsApp number of the agent customers contact to arrange payment and ask
// questions — used by the header "Contact Agent" button and the Checkout page.
// Set VITE_AGENT_WHATSAPP_NUMBER in your .env; the fallback is a dummy number.
export const AGENT_WHATSAPP_NUMBER = import.meta.env.VITE_AGENT_WHATSAPP_NUMBER || '+94 00 000 0000';

// True only for the static portfolio demo (`npm run build:demo`).
export const IS_DEMO = import.meta.env.VITE_DEMO === 'true';

// Ad form limits — keep in step with backend/ and hostinger/php.
export const MAX_DESCRIPTION_LENGTH = 15000;
export const MAX_IMAGES = 3;

export const AUTH_TOKEN_KEY = 'adsl_token';
export const AUTH_USER_KEY = 'adsl_user';
