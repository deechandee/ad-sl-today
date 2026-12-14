# AD SL Today

A family-friendly classified ads platform for Sri Lanka, with a mixed English / Sinhala interface.

**Live demo: https://deechandee.github.io/ad-sl-today/**

The demo is a static build: a mock API runs in your browser with sample listings, so nothing you
do there is shared or stored on a server. Use **Try as user** or **Try as admin** to sign in.

| Home | Admin dashboard | Mobile |
|---|---|---|
| ![Home page](docs/screenshots/home.png) | ![Admin dashboard](docs/screenshots/admin.png) | ![Mobile view](docs/screenshots/mobile.png) |

## Features

- Multi-step ad posting with categories, up to 3 photos (compressed in the browser) and two phone numbers
- Checkout that issues a unique user code; payment is arranged manually with an agent on WhatsApp
- Admin approval before an ad is public, with rejection reasons and review of owner edits
- Ad levels (Normal / Featured / Top Ad) with boosted ordering and expiry
- Favourites, likes, view counts, sharing, search and category filters
- Role-based access: user, moderator, admin assistant, admin

## Stack

| Part | Technology |
|---|---|
| Frontend (`frontend/`) | React, Vite, Tailwind CSS, React Router |
| API (`backend/`) | Node.js, Express, MongoDB (Mongoose), JWT, bcrypt |
| Shared-hosting port (`hostinger/`) | PHP + MySQL with the same `/api/v1` contract |

## Run locally

API (needs Node.js and MongoDB):

```bash
cd backend && cp .env.example .env && npm install && npm run seed:categories && npm run seed:ad-levels && npm run dev
```

Web app:

```bash
cd frontend && cp .env.example .env && npm install && npm run dev
```

Static demo build (no API needed):

```bash
cd frontend && npm install && npm run build:demo
```

For PHP + MySQL hosting see [hostinger/DEPLOY.md](hostinger/DEPLOY.md).

Demo photos are from Unsplash.
