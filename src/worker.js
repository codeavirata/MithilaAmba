// Real-estate marketplace on Cloudflare Workers + D1 (port of the PHP version).
import page from './index.html';
import sample from './sample-data.json';

const MAX_UPLOAD = 1_500_000; // D1 rows are capped at 2 MB; the browser resizes photos first.
const PRESETS = ['villa', 'penthouse', 'towers', 'apartment', 'commercial', 'hero']
  .map((n) => `assets/images/opt_${n}.jpg`);
const INTENTS = ['Sale', 'Rent', 'New Launch'];
const TYPES = ['Apartment', 'Villa', 'Penthouse', 'Commercial'];

const SCHEMA = [
  `CREATE TABLE IF NOT EXISTS partners (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role TEXT NOT NULL CHECK(role IN ('Builder','Broker')),
    agency_name TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, email TEXT NOT NULL UNIQUE,
    phone TEXT NOT NULL, rera_id TEXT NOT NULL, password_hash TEXT NOT NULL,
    rating REAL NOT NULL DEFAULT 4.8, is_sample INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)`,
  `CREATE TABLE IF NOT EXISTS properties (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    partner_id INTEGER NOT NULL REFERENCES partners(id) ON DELETE CASCADE,
    title TEXT NOT NULL, intent TEXT NOT NULL, type TEXT NOT NULL,
    city TEXT NOT NULL, locality TEXT NOT NULL,
    price_lakhs REAL NOT NULL DEFAULT 0, price_monthly INTEGER NOT NULL DEFAULT 0,
    area INTEGER NOT NULL, bhk INTEGER NOT NULL DEFAULT 0, baths INTEGER NOT NULL DEFAULT 2,
    possession TEXT NOT NULL, facing TEXT NOT NULL, rera_id TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'Active' CHECK(status IN ('Active','Under Offer','Sold')),
    featured INTEGER NOT NULL DEFAULT 0, views INTEGER NOT NULL DEFAULT 0,
    image_url TEXT NOT NULL, amenities_json TEXT NOT NULL DEFAULT '[]',
    description TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)`,
  `CREATE TABLE IF NOT EXISTS inquiries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL REFERENCES properties(id) ON DELETE CASCADE,
    partner_id INTEGER NOT NULL REFERENCES partners(id) ON DELETE CASCADE,
    buyer_name TEXT NOT NULL, buyer_contact TEXT NOT NULL, visit_date TEXT NOT NULL,
    visit_type TEXT NOT NULL, message TEXT DEFAULT '',
    status TEXT NOT NULL DEFAULT 'New' CHECK(status IN ('New','Confirmed','Completed')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)`,
  `CREATE TABLE IF NOT EXISTS sessions (
    token_hash TEXT PRIMARY KEY,
    partner_id INTEGER NOT NULL REFERENCES partners(id) ON DELETE CASCADE,
    expires_at INTEGER NOT NULL)`,
  `CREATE TABLE IF NOT EXISTS images (
    name TEXT PRIMARY KEY, partner_id INTEGER NOT NULL, mime TEXT NOT NULL, data BLOB NOT NULL)`,
  `CREATE TABLE IF NOT EXISTS meta (key TEXT PRIMARY KEY)`,
];

let ready; // per-isolate cache of the one-time database setup
function initDb(db) {
  ready ??= (async () => {
    await db.batch(SCHEMA.map((sql) => db.prepare(sql)));
    if (await db.prepare(`SELECT 1 FROM meta WHERE key = 'seeded'`).first()) return;
    // One transaction, INSERT OR IGNORE with fixed ids: safe if two requests race.
    const insert = (table, row) => {
      const keys = Object.keys(row);
      return db.prepare(`INSERT OR IGNORE INTO ${table} (${keys}) VALUES (${keys.map(() => '?')})`)
        .bind(...keys.map((k) => row[k]));
    };
    await db.batch([
      // '!' is not a valid hash, so nobody can sign in to a sample account.
      ...sample.partners.map((p) => insert('partners', { ...p, password_hash: '!', is_sample: 1 })),
      ...sample.properties.map((p) => insert('properties', p)),
      db.prepare(`INSERT OR IGNORE INTO meta (key) VALUES ('seeded')`),
    ]);
  })().catch((e) => { ready = undefined; throw e; });
  return ready;
}

// ---------- helpers ----------
class HttpError extends Error {
  constructor(status, message) { super(message); this.status = status; }
}
const fail = (status, message) => { throw new HttpError(status, message); };
const json = (body, status = 200, headers = {}) => new Response(JSON.stringify(body), {
  status,
  headers: {
    'Content-Type': 'application/json; charset=utf-8',
    'Cache-Control': 'no-store',
    'X-Content-Type-Options': 'nosniff',
    ...headers,
  },
});
const text = (v, max = 200) => String(v ?? '').trim().slice(0, max);
const int = (v) => Math.trunc(Number(v)) || 0;
const hex = (buf) => [...new Uint8Array(buf)].map((b) => b.toString(16).padStart(2, '0')).join('');
const randomHex = (n = 32) => hex(crypto.getRandomValues(new Uint8Array(n)));
const sha256 = async (s) => hex(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(s)));
const escapeHtml = (s) => String(s).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);

async function pbkdf2(password, salt) {
  const key = await crypto.subtle.importKey('raw', new TextEncoder().encode(password), 'PBKDF2', false, ['deriveBits']);
  return hex(await crypto.subtle.deriveBits(
    { name: 'PBKDF2', hash: 'SHA-256', salt: new TextEncoder().encode(salt), iterations: 100_000 }, key, 256));
}

function getCookie(request, name) {
  const match = (request.headers.get('Cookie') || '').match(new RegExp(`(?:^|;\\s*)${name}=([a-f0-9]+)`));
  return match ? match[1] : '';
}
function cookie(request, name, value, maxAge) {
  const secure = new URL(request.url).protocol === 'https:' ? '; Secure' : '';
  return `${name}=${value}; Path=/; HttpOnly; SameSite=Lax; Max-Age=${maxAge}${secure}`;
}

const publicPartner = (r) => ({
  id: r.id, role: r.role, agency_name: r.agency_name, slug: r.slug,
  email: r.email, phone: r.phone, rera_id: r.rera_id, rating: r.rating,
});

async function currentPartner(request, db) {
  const sid = getCookie(request, 'sid');
  if (!sid) return null;
  const row = await db.prepare(`SELECT pt.* FROM sessions s JOIN partners pt ON pt.id = s.partner_id
    WHERE s.token_hash = ? AND s.expires_at > ?`).bind(await sha256(sid), Date.now()).first();
  return row ? publicPartner(row) : null;
}
async function requirePartner(request, db) {
  return (await currentPartner(request, db))
    ?? fail(401, 'Authentication required. Please sign in to Builder & Broker Studio.');
}

async function signIn(request, db, partner) {
  const token = randomHex();
  const week = 7 * 86400;
  await db.batch([
    db.prepare('DELETE FROM sessions WHERE expires_at < ?').bind(Date.now()),
    db.prepare('INSERT INTO sessions (token_hash, partner_id, expires_at) VALUES (?, ?, ?)')
      .bind(await sha256(token), partner.id, Date.now() + week * 1000),
  ]);
  return { 'Set-Cookie': cookie(request, 'sid', token, week) };
}

async function readBody(request) {
  const type = request.headers.get('Content-Type') || '';
  if (type.includes('form')) return Object.fromEntries(await request.formData());
  const body = await request.json().catch(() => ({}));
  return body && typeof body === 'object' ? body : {};
}

// ---------- auth ----------
async function auth(request, env, url) {
  const db = env.DB;
  const action = url.searchParams.get('action');

  if (request.method === 'GET' && action === 'me') {
    return json({ ok: true, csrf_token: getCookie(request, 'csrf'), partner: await currentPartner(request, db) });
  }
  if (request.method !== 'POST') fail(405, 'Method not allowed');

  if (action === 'register') {
    const data = await readBody(request);
    const role = data.role === 'Builder' ? 'Builder' : 'Broker';
    const agency = text(data.agency_name, 120);
    const email = text(data.email, 160).toLowerCase();
    const phone = text(data.phone, 30);
    const rera = text(data.rera_id, 80);
    const password = String(data.password ?? '');
    if (!agency || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || !phone || !rera) {
      fail(422, 'Please complete Agency Name, valid Email, Phone/WhatsApp, and RERA ID.');
    }
    if (password.length < 8 || password.length > 200) fail(422, 'Password must be at least 8 characters long.');
    if (await db.prepare('SELECT 1 FROM partners WHERE email = ?').bind(email).first()) {
      fail(409, 'An account with this email already exists. Please sign in.');
    }
    const base = agency.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'partner';
    let slug = base;
    for (let i = 2; await db.prepare('SELECT 1 FROM partners WHERE slug = ?').bind(slug).first(); i++) {
      slug = `${base}-${i}`;
    }
    const salt = randomHex(16);
    const hash = `${salt}:${await pbkdf2(password, salt)}`;
    const row = await db.prepare(`INSERT INTO partners (role, agency_name, slug, email, phone, rera_id, password_hash)
      VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING *`).bind(role, agency, slug, email, phone, rera, hash).first();
    const partner = publicPartner(row);
    return json({ ok: true, partner }, 201, await signIn(request, db, partner));
  }

  if (action === 'login') {
    const data = await readBody(request);
    const email = text(data.email, 160).toLowerCase();
    const password = String(data.password ?? '');
    if (!email || !password) fail(422, 'Email and password are required.');
    const row = await db.prepare('SELECT * FROM partners WHERE email = ? AND is_sample = 0').bind(email).first();
    const [salt, hash] = String(row?.password_hash ?? '').split(':');
    if (!row || (await pbkdf2(password, salt)) !== hash) fail(401, 'Invalid email or password.');
    const partner = publicPartner(row);
    return json({ ok: true, partner }, 200, await signIn(request, db, partner));
  }

  if (action === 'logout') {
    await db.prepare('DELETE FROM sessions WHERE token_hash = ?').bind(await sha256(getCookie(request, 'sid'))).run();
    return json({ ok: true }, 200, { 'Set-Cookie': cookie(request, 'sid', '', 0) });
  }
  fail(400, 'Unknown auth action.');
}

// ---------- properties ----------
function formatProperty(r) {
  let amenities = [];
  try { amenities = JSON.parse(r.amenities_json); } catch {}
  return {
    id: r.id, partnerId: r.partner_id, title: r.title, intent: r.intent, type: r.type,
    city: r.city, locality: r.locality, priceLakhs: r.price_lakhs, priceMonthly: r.price_monthly,
    area: r.area, bhk: r.bhk, baths: r.baths, possession: r.possession, facing: r.facing,
    reraId: r.rera_id, status: r.status, featured: !!r.featured, views: r.views,
    image: r.image_url, amenities: Array.isArray(amenities) ? amenities : [],
    description: r.description, createdAt: r.created_at,
    sellerRole: r.seller_role, sellerName: r.seller_name, sellerSlug: r.seller_slug,
    sellerPhone: r.seller_phone, rating: r.seller_rating, leadCount: r.lead_count,
    isSample: !!r.is_sample,
  };
}

async function saveImage(db, file, partnerId) {
  if (file.size > MAX_UPLOAD) fail(400, 'Image is too large. Please use a photo under 1.5 MB.');
  const bytes = new Uint8Array(await file.arrayBuffer());
  const starts = (...sig) => sig.every((b, i) => bytes[i] === b);
  const type = starts(0xff, 0xd8, 0xff) ? ['image/jpeg', 'jpg']
    : starts(0x89, 0x50, 0x4e, 0x47) ? ['image/png', 'png']
    : starts(0x52, 0x49, 0x46, 0x46) && String.fromCharCode(...bytes.slice(8, 12)) === 'WEBP' ? ['image/webp', 'webp']
    : fail(400, 'Only JPG, PNG, and WebP images are permitted.');
  const name = `prop_${randomHex(12)}.${type[1]}`;
  await db.prepare('INSERT INTO images (name, partner_id, mime, data) VALUES (?, ?, ?, ?)')
    .bind(name, partnerId, type[0], bytes.buffer).run();
  return `uploads/${name}`;
}

const dropUnusedImages = (db, partnerId) => db.prepare(`DELETE FROM images WHERE partner_id = ?
  AND 'uploads/' || name NOT IN (SELECT image_url FROM properties)`).bind(partnerId).run();

async function properties(request, env, url) {
  const db = env.DB;
  const q = url.searchParams;
  const samples = env.SHOW_SAMPLE_DATA === 'true';
  const select = `SELECT p.*, pt.role AS seller_role, pt.agency_name AS seller_name, pt.slug AS seller_slug,
      pt.phone AS seller_phone, pt.rating AS seller_rating, pt.is_sample,
      (SELECT COUNT(*) FROM inquiries iq WHERE iq.property_id = p.id) AS lead_count
    FROM properties p JOIN partners pt ON pt.id = p.partner_id`;

  if (request.method === 'GET') {
    const where = samples ? [] : ['pt.is_sample = 0'];
    if (q.get('id')) {
      const id = int(q.get('id'));
      await db.prepare('UPDATE properties SET views = views + 1 WHERE id = ?').bind(id).run();
      const row = await db.prepare(`${select} WHERE ${['p.id = ?', ...where].join(' AND ')}`).bind(id).first();
      if (!row) fail(404, 'Property not found.');
      return json({ ok: true, property: formatProperty(row) });
    }

    const params = [];
    const add = (sql, ...values) => { where.push(sql); params.push(...values); };
    const given = (k) => { const v = text(q.get(k), 100); return v && v !== 'All' ? v : ''; };
    if (q.get('mine')) add('p.partner_id = ?', (await requirePartner(request, db)).id);
    if (given('partner')) add('pt.slug = ?', given('partner'));
    if (given('intent')) add('p.intent = ?', given('intent'));
    if (given('type')) add('p.type = ?', given('type'));
    if (given('sellerRole')) add('pt.role = ?', given('sellerRole'));
    if (given('city')) add('p.city = ?', given('city'));
    if (q.get('readyOnly') === '1') add(`p.possession IN ('Ready to Move','Immediate')`);
    if (given('bhk')) {
      const bhk = int(given('bhk'));
      if (bhk >= 4) add('p.bhk >= 4'); else add('p.bhk = ?', bhk);
    }
    // instr() instead of LIKE: D1 limits LIKE patterns to 50 bytes.
    if (given('amenity')) add('instr(p.amenities_json, ?) > 0', `"${given('amenity')}"`);
    if (given('q')) {
      const cols = ['p.title', 'p.city', 'p.locality', 'pt.agency_name', 'p.rera_id'];
      add(`(${cols.map((c) => `instr(lower(${c}), ?) > 0`).join(' OR ')})`,
        ...cols.map(() => given('q').toLowerCase()));
    }
    const price = `(CASE WHEN p.intent = 'Rent' THEN p.price_monthly ELSE p.price_lakhs * 100000 END)`;
    const order = {
      featured: 'p.featured DESC, p.id DESC', newest: 'p.id DESC',
      'price-asc': `${price} ASC`, 'price-desc': `${price} DESC`, 'area-desc': 'p.area DESC',
    };
    const sql = `${select}${where.length ? ` WHERE ${where.join(' AND ')}` : ''} ORDER BY ${
      Object.hasOwn(order, q.get('sort')) ? order[q.get('sort')] : order.featured}`;
    const { results } = await db.prepare(sql).bind(...params).all();
    return json({ ok: true, count: results.length, properties: results.map(formatProperty) });
  }

  const partner = await requirePartner(request, db);

  if (request.method === 'POST') {
    const data = await readBody(request);
    const id = int(data.id);
    const isUpdate = q.get('action') === 'update';
    if (isUpdate && !(await db.prepare('SELECT 1 FROM properties WHERE id = ? AND partner_id = ?')
      .bind(id, partner.id).first())) fail(403, 'Listing not found or unauthorized.');

    const intent = INTENTS.includes(data.intent) ? data.intent : 'Sale';
    const price = Number(data.price) || 0;
    const title = text(data.title, 160), city = text(data.city, 80);
    const locality = text(data.locality, 120), description = text(data.description, 4000);
    if (!title || !city || !locality || price <= 0 || !description) {
      fail(422, 'Title, city, locality, price, and description are required.');
    }
    let amenities = data.amenities;
    if (typeof amenities === 'string') { try { amenities = JSON.parse(amenities); } catch { amenities = []; } }
    amenities = Array.isArray(amenities) ? amenities.slice(0, 20).map((a) => text(a, 40)) : [];

    const preset = String(data.preset_image ?? '');
    let image = PRESETS.includes(preset) ? preset : PRESETS[0];
    if (/^uploads\/prop_[a-f0-9]+\.(jpg|png|webp)$/.test(preset) && await db.prepare(
      'SELECT 1 FROM images WHERE name = ? AND partner_id = ?').bind(preset.slice(8), partner.id).first()) image = preset;
    if (data.photo?.size) image = await saveImage(db, data.photo, partner.id);

    const values = [
      title, intent, TYPES.includes(data.type) ? data.type : 'Apartment', city, locality,
      intent === 'Rent' ? 0 : price, intent === 'Rent' ? Math.round(price) : 0,
      Math.max(100, int(data.area)), Math.max(0, int(data.bhk)), Math.max(1, int(data.baths) || 2),
      text(data.possession, 60) || 'Ready to Move', text(data.facing, 60) || 'East (Vastu Compliant)',
      text(data.rera_id, 80) || partner.rera_id, image, JSON.stringify(amenities), description,
    ];
    const cols = ['title', 'intent', 'type', 'city', 'locality', 'price_lakhs', 'price_monthly', 'area', 'bhk',
      'baths', 'possession', 'facing', 'rera_id', 'image_url', 'amenities_json', 'description'];

    if (isUpdate) {
      await db.prepare(`UPDATE properties SET ${cols.map((c) => `${c} = ?`)} WHERE id = ? AND partner_id = ?`)
        .bind(...values, id, partner.id).run();
      await dropUnusedImages(db, partner.id);
      return json({ ok: true, id, message: 'Property updated successfully.' });
    }
    const row = await db.prepare(`INSERT INTO properties (partner_id, featured, views, ${cols})
      VALUES (?, 1, 1, ${cols.map(() => '?')}) RETURNING id`).bind(partner.id, ...values).first();
    return json({ ok: true, id: row.id, message: 'Property published to live marketplace.' }, 201);
  }

  if (request.method === 'PATCH') {
    const data = await readBody(request);
    if (!['Active', 'Under Offer', 'Sold'].includes(data.status)) fail(422, 'Invalid status value.');
    const res = await db.prepare('UPDATE properties SET status = ? WHERE id = ? AND partner_id = ?')
      .bind(data.status, int(data.id), partner.id).run();
    if (!res.meta.changes) fail(403, 'Property not found or unauthorized.');
    return json({ ok: true, status: data.status });
  }

  if (request.method === 'DELETE') {
    const id = int(q.get('id'));
    const res = await db.prepare('DELETE FROM properties WHERE id = ? AND partner_id = ?').bind(id, partner.id).run();
    if (!res.meta.changes) fail(403, 'Property not found or unauthorized.');
    await dropUnusedImages(db, partner.id);
    return json({ ok: true, deleted_id: id });
  }
  fail(405, 'Method not allowed');
}

// ---------- site visit inquiries ----------
async function inquiries(request, env) {
  const db = env.DB;
  if (request.method === 'GET') {
    const partner = await requirePartner(request, db);
    const { results } = await db.prepare(`SELECT iq.*, p.title AS property_title, p.city AS property_city,
        p.locality AS property_locality FROM inquiries iq JOIN properties p ON p.id = iq.property_id
        WHERE iq.partner_id = ? ORDER BY iq.id DESC`).bind(partner.id).all();
    return json({ ok: true, inquiries: results });
  }
  if (request.method === 'POST') {
    const data = await readBody(request);
    const name = text(data.buyer_name, 120), contact = text(data.buyer_contact, 120);
    const date = text(data.visit_date, 10);
    if (!int(data.property_id) || !name || !contact || !/^\d{4}-\d{2}-\d{2}$/.test(date)) {
      fail(422, 'Please enter your name, phone/email, and preferred visit date.');
    }
    const prop = await db.prepare(`SELECT p.id, p.partner_id, pt.is_sample FROM properties p
      JOIN partners pt ON pt.id = p.partner_id WHERE p.id = ?`).bind(int(data.property_id)).first();
    if (!prop) fail(404, 'Selected property was not found.');
    if (prop.is_sample) fail(422, 'This is a sample listing, so visits cannot be booked.');
    const type = data.visit_type === 'Live Video Tour' ? 'Live Video Tour' : 'In-Person Site Visit';
    const res = await db.prepare(`INSERT INTO inquiries
      (property_id, partner_id, buyer_name, buyer_contact, visit_date, visit_type, message) VALUES (?, ?, ?, ?, ?, ?, ?)`)
      .bind(prop.id, prop.partner_id, name, contact, date, type, text(data.message, 1000)).run();
    return json({ ok: true, id: res.meta.last_row_id, message: 'Site visit request submitted successfully.' }, 201);
  }
  if (request.method === 'PATCH') {
    const partner = await requirePartner(request, db);
    const data = await readBody(request);
    if (!['New', 'Confirmed', 'Completed'].includes(data.status)) fail(422, 'Invalid lead status.');
    const res = await db.prepare('UPDATE inquiries SET status = ? WHERE id = ? AND partner_id = ?')
      .bind(data.status, int(data.id), partner.id).run();
    if (!res.meta.changes) fail(403, 'Lead not found or unauthorized.');
    return json({ ok: true, status: data.status });
  }
  fail(405, 'Method not allowed');
}

// ---------- router ----------
function renderPage(request, env, url) {
  const csrf = getCookie(request, 'csrf') || randomHex();
  const values = {
    CSRF: csrf,
    PARTNER: url.searchParams.get('partner') ?? '',
    APP_NAME: env.APP_NAME || 'My Estates',
    APP_TAGLINE: env.APP_TAGLINE || '',
  };
  const html = page.replace(/\{\{(\w+)\}\}/g, (m, key) => (key in values ? escapeHtml(values[key]) : m));
  return new Response(html, {
    headers: {
      'Content-Type': 'text/html; charset=utf-8',
      'Cache-Control': 'no-store',
      'X-Content-Type-Options': 'nosniff',
      'X-Frame-Options': 'SAMEORIGIN',
      'Referrer-Policy': 'strict-origin-when-cross-origin',
      'Set-Cookie': cookie(request, 'csrf', csrf, 7 * 86400),
    },
  });
}

const routes = { auth, properties, inquiries };

export default {
  async fetch(request, env) {
    const url = new URL(request.url);
    try {
      if (url.pathname === '/' && ['GET', 'HEAD'].includes(request.method)) return renderPage(request, env, url);

      const upload = url.pathname.match(/^\/uploads\/(prop_[a-f0-9]+\.(?:jpg|png|webp))$/);
      const api = url.pathname.match(/^\/api\/(auth|properties|inquiries)$/);
      if (!upload && !api) return new Response('Not found', { status: 404 });

      await initDb(env.DB);
      if (upload) {
        const row = await env.DB.prepare('SELECT mime, data FROM images WHERE name = ?').bind(upload[1]).first();
        if (!row) return new Response('Not found', { status: 404 });
        return new Response(new Uint8Array(row.data), {
          headers: { 'Content-Type': row.mime, 'Cache-Control': 'public, max-age=86400', 'X-Content-Type-Options': 'nosniff' },
        });
      }
      if (!['GET', 'HEAD'].includes(request.method)) {
        const token = getCookie(request, 'csrf');
        if (!token || request.headers.get('X-CSRF-Token') !== token) {
          fail(403, 'Invalid or expired security token. Please refresh the page.');
        }
      }
      return await routes[api[1]](request, env, url);
    } catch (e) {
      if (e instanceof HttpError) return json({ ok: false, error: e.message }, e.status);
      console.error(e);
      return json({ ok: false, error: 'Server error. Please try again.' }, 500);
    }
  },
};
