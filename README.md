# MithilaAmba: real-estate marketplace on Cloudflare Workers

Builders and brokers register, publish listings with photos and receive site-visit requests.

## Change the website name
Edit `APP_NAME` (and `APP_TAGLINE`) in [`wrangler.jsonc`](wrangler.jsonc) and commit. Cloudflare redeploys automatically.
Set it in this file, not only in the Cloudflare dashboard: each deploy overwrites dashboard variables.

## Publish (first time)
1. Cloudflare dashboard → Workers & Pages → Create → Import a repository → `MithilaAmba`.
2. Project name: `mithilaamba` (must match `name` in `wrangler.jsonc`).
3. Deploy command: `npx wrangler deploy` (default). No build command.

The D1 database is created on the first deploy and its tables on the first visit.

## Before real launch
Set `SHOW_SAMPLE_DATA` to `"false"` to hide the demo listings. Sample accounts cannot sign in.

## Layout
- `src/worker.js`: API, sessions, database
- `src/index.html`: page template
- `public/assets/`: CSS, JS, images
- `php-original/`: the original PHP version (not deployed)

Local run: `npm install && npm run dev`

Uploaded photos are stored in D1 (resized in the browser, max 1.5 MB each).
