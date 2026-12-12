(() => {
  const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const INITIAL_PARTNER_SLUG = document.querySelector('meta[name="initial-partner"]')?.content || '';

  const APP_NAME = document.querySelector('meta[name="app-name"]')?.content || '';

  const PHOTO_GALLERY = [
    { id: 'villa', label: 'Courtyard Villa', src: 'assets/images/opt_villa.jpg' },
    { id: 'penthouse', label: 'Sky Penthouse', src: 'assets/images/opt_penthouse.jpg' },
    { id: 'towers', label: 'Sky Towers', src: 'assets/images/opt_towers.jpg' },
    { id: 'apartment', label: 'Sunlit Suite', src: 'assets/images/opt_apartment.jpg' },
    { id: 'commercial', label: 'Commercial', src: 'assets/images/opt_commercial.jpg' },
    { id: 'hero', label: 'Pool Villa', src: 'assets/images/opt_hero.jpg' },
  ];

  const ALL_AMENITIES = [
    { name: 'Infinity Pool', icon: 'waves' },
    { name: '24/7 Concierge', icon: 'concierge-bell' },
    { name: 'EV Charging', icon: 'zap' },
    { name: 'Smart Home', icon: 'cpu' },
    { name: 'Private Terrace', icon: 'sun' },
    { name: 'Clubhouse & Spa', icon: 'sparkles' },
    { name: 'Landscaped Gardens', icon: 'trees' },
    { name: 'Biometric Security', icon: 'shield-check' },
    { name: 'Fitness Studio', icon: 'dumbbell' },
    { name: 'Solar Power', icon: 'sun-medium' },
    { name: 'Sky Lounge', icon: 'cloud' },
    { name: 'Valet Parking', icon: 'car' },
  ];

  function loadLocalList(key) {
    try {
      const parsed = JSON.parse(localStorage.getItem(key) || '[]');
      return Array.isArray(parsed) ? parsed : [];
    } catch {
      return [];
    }
  }

  function saveLocalList(key, arr) {
    try { localStorage.setItem(key, JSON.stringify(arr)); } catch {}
  }

  const state = {
    activeView: INITIAL_PARTNER_SLUG ? 'portfolio' : 'explore',
    studioTab: 'inventory',
    layoutMode: 'grid',
    partner: null,
    properties: [],
    myProperties: [],
    myLeads: [],
    portfolioSlug: INITIAL_PARTNER_SLUG || '',
    portfolioProperties: [],
    savedIds: loadLocalList('avasa_saved_ids'),
    compareIds: loadLocalList('avasa_compare_ids'),
    filters: {
      q: '',
      intent: 'All',
      type: 'All',
      sellerRole: 'All',
      bhk: 'All',
      city: 'All',
      readyOnly: false,
      amenity: '',
      sort: 'featured',
    },
    formSelectedAmenities: ['Infinity Pool', 'Smart Home', 'Biometric Security', 'EV Charging'],
    formSelectedPhoto: PHOTO_GALLERY[0].src,
  };

  // =========================================================================
  // AJAX API HELPER
  // =========================================================================
  async function apiRequest(url, options = {}) {
    const headers = new Headers(options.headers || {});
    if (CSRF_TOKEN) headers.set('X-CSRF-Token', CSRF_TOKEN);
    if (!(options.body instanceof FormData) && options.body && !headers.has('Content-Type')) {
      headers.set('Content-Type', 'application/json');
    }
    const res = await fetch(url, { credentials: 'same-origin', ...options, headers });
    const data = await res.json().catch(() => ({ ok: false, error: 'Invalid server response' }));
    if (!res.ok || data.ok === false) {
      throw new Error(data.error || `Request failed (${res.status})`);
    }
    return data;
  }

  async function shrinkPhoto(file) {
    try {
      const bitmap = await createImageBitmap(file);
      const scale = Math.min(1, 1600 / Math.max(bitmap.width, bitmap.height));
      const canvas = document.createElement('canvas');
      canvas.width = Math.round(bitmap.width * scale);
      canvas.height = Math.round(bitmap.height * scale);
      const ctx = canvas.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
      const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.82));
      return blob ? new File([blob], 'photo.jpg', { type: 'image/jpeg' }) : file;
    } catch {
      return file;
    }
  }

  // =========================================================================
  // FORMATTING & TOASTS
  // =========================================================================
  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatINRPrice(prop) {
    if (prop.intent === 'Rent') {
      const m = Number(prop.priceMonthly) || 0;
      return m >= 100000 ? `₹${(m / 100000).toFixed(2).replace(/\.00$/, '')} L/mo` : `₹${m.toLocaleString('en-IN')}/mo`;
    }
    const l = Number(prop.priceLakhs) || 0;
    return l >= 100 ? `₹${(l / 100).toFixed(2).replace(/\.00$/, '')} Cr` : `₹${l.toFixed(0)} L`;
  }

  function formatPricePerSqft(prop) {
    const area = Number(prop.area) || 0;
    if (!area) return '—';
    const rupees = prop.intent === 'Rent' ? (Number(prop.priceMonthly) || 0) : (Number(prop.priceLakhs) || 0) * 100000;
    return `₹${Math.round(rupees / area).toLocaleString('en-IN')}/sq.ft`;
  }

  function showToast(msg, type = 'success') {
    const container = document.getElementById('toastContainer');
    const el = document.createElement('div');
    const bg = type === 'error' ? 'bg-rose-600' : type === 'info' ? 'bg-slate-900' : 'bg-emerald-700';
    el.className = `${bg} text-white px-4 py-3 rounded-xl shadow-lg text-sm font-medium flex items-center gap-2 pointer-events-auto transition-all`;
    el.textContent = msg;
    container.appendChild(el);
    setTimeout(() => el.remove(), 3400);
  }

  function buildWhatsAppUrl(phone, text) {
    const cleanPhone = String(phone || '').replace(/[^\d]/g, '');
    return `https://wa.me/${cleanPhone}?text=${encodeURIComponent(text)}`;
  }

  // =========================================================================
  // DATA LOADERS (AJAX)
  // =========================================================================
  async function loadSession() {
    try {
      const res = await apiRequest('api/auth?action=me');
      state.partner = res.partner || null;
    } catch {
      state.partner = null;
    }
  }

  async function fetchMarketplaceProperties() {
    const f = state.filters;
    const params = new URLSearchParams();
    if (f.q.trim()) params.set('q', f.q.trim());
    if (f.intent !== 'All') params.set('intent', f.intent);
    if (f.type !== 'All') params.set('type', f.type);
    if (f.sellerRole !== 'All') params.set('sellerRole', f.sellerRole);
    if (f.bhk !== 'All') params.set('bhk', f.bhk);
    if (f.city !== 'All') params.set('city', f.city);
    if (f.readyOnly) params.set('readyOnly', '1');
    if (f.amenity) params.set('amenity', f.amenity);
    params.set('sort', f.sort);

    const res = await apiRequest(`api/properties?${params.toString()}`);
    state.properties = res.properties || [];
    renderExplore();
  }

  async function fetchPartnerWorkspaceData() {
    if (!state.partner) {
      renderPartnerStudio();
      return;
    }
    const [invRes, leadsRes] = await Promise.all([
      apiRequest('api/properties?mine=1'),
      apiRequest('api/inquiries'),
    ]);
    state.myProperties = invRes.properties || [];
    state.myLeads = leadsRes.inquiries || [];
    renderPartnerStudio();
  }

  async function fetchPortfolio(slug) {
    state.portfolioSlug = slug;
    const res = await apiRequest(`api/properties?partner=${encodeURIComponent(slug)}`);
    state.portfolioProperties = res.properties || [];
    renderPortfolioView();
  }

  // =========================================================================
  // CARD & VIEW RENDERERS
  // =========================================================================
  function renderPropertyCard(prop, layout = 'grid') {
    const isSaved = state.savedIds.includes(prop.id);
    const isCompared = state.compareIds.includes(prop.id);
    const isList = layout === 'list';

    const sellerBadge = prop.sellerRole === 'Builder'
      ? `<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-900/90 text-amber-300 text-[11px] font-semibold">Builder Direct</span>`
      : `<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white/95 text-indigo-700 text-[11px] font-semibold border border-indigo-100">Verified Broker</span>`;

    return `
      <article class="group bg-white rounded-2xl border border-slate-200/85 overflow-hidden shadow-sm card-hover flex ${isList ? 'flex-col md:flex-row' : 'flex-col'}">
        <div class="relative ${isList ? 'md:w-80 shrink-0 h-56 md:h-auto' : 'aspect-[4/3]'} overflow-hidden bg-slate-100">
          <img src="${escapeHtml(prop.image)}" alt="${escapeHtml(prop.title)}" data-open-prop="${prop.id}" class="w-full h-full object-cover img-zoom cursor-pointer" />
          <div class="absolute inset-0 bg-gradient-to-t from-slate-950/60 via-transparent to-slate-950/20 pointer-events-none"></div>
          <div class="absolute top-3 left-3 right-3 flex items-start justify-between gap-2">
            <div class="flex flex-wrap gap-1.5">
              <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-600 text-white">${escapeHtml(prop.intent)}</span>
              ${sellerBadge}
              ${prop.isSample ? '<span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-400 text-slate-900">Sample</span>' : ''}
            </div>
            <div class="flex gap-1.5">
              <button type="button" data-toggle-compare="${prop.id}" class="w-8 h-8 rounded-full flex items-center justify-center ${isCompared ? 'bg-slate-900 text-amber-400' : 'bg-white/90 text-slate-700'}"><i data-lucide="scale" class="w-4 h-4"></i></button>
              <button type="button" data-toggle-save="${prop.id}" class="w-8 h-8 rounded-full flex items-center justify-center ${isSaved ? 'bg-rose-500 text-white' : 'bg-white/90 text-slate-700'}"><i data-lucide="heart" class="w-4 h-4 ${isSaved ? 'fill-current' : ''}"></i></button>
            </div>
          </div>
          <div class="absolute bottom-3 left-3 right-3 flex items-end justify-between text-white">
            <div>
              <p class="text-xl font-bold leading-none">${formatINRPrice(prop)}</p>
              <p class="text-[11px] text-slate-200 mt-1">${formatPricePerSqft(prop)} · ${escapeHtml(prop.possession)}</p>
            </div>
            <span class="px-2 py-0.5 rounded-md bg-emerald-500/25 border border-emerald-300/40 text-[10px] font-semibold text-emerald-100">RERA</span>
          </div>
        </div>
        <div class="p-4 sm:p-5 flex-1 flex flex-col justify-between">
          <div>
            <p class="text-xs text-slate-500 truncate">${escapeHtml(prop.locality)}, ${escapeHtml(prop.city)}</p>
            <h3 data-open-prop="${prop.id}" class="font-display text-lg font-semibold text-slate-900 leading-snug line-clamp-1 cursor-pointer hover:text-amber-700 mt-0.5">${escapeHtml(prop.title)}</h3>
            <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600 pb-3 border-b border-slate-100">
              <span class="font-medium text-slate-800">${prop.bhk ? `${prop.bhk} BHK` : escapeHtml(prop.type)}</span>
              <span>${prop.baths} Baths</span>
              <span>${Number(prop.area).toLocaleString('en-IN')} sq.ft</span>
            </div>
            <div class="mt-3 flex flex-wrap gap-1.5">
              ${(prop.amenities || []).slice(0, 3).map((a) => `<span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-medium">${escapeHtml(a)}</span>`).join('')}
            </div>
          </div>
          <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
            <button type="button" data-open-portfolio="${escapeHtml(prop.sellerSlug)}" class="text-xs font-semibold text-slate-800 hover:text-amber-700 underline decoration-slate-300 underline-offset-2 truncate">${escapeHtml(prop.sellerName)}</button>
            <button type="button" data-open-prop="${prop.id}" class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold shrink-0">Explore</button>
          </div>
        </div>
      </article>
    `;
  }

  function renderNavigation() {
    document.querySelectorAll('.nav-btn').forEach((btn) => {
      const active = btn.dataset.nav === state.activeView;
      btn.className = `nav-btn px-3.5 py-1.5 rounded-lg text-sm font-medium transition-all flex items-center gap-1.5 ${
        active ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
      }`;
    });
    const sb = document.getElementById('navSavedBadge');
    sb.textContent = state.savedIds.length;
    sb.classList.toggle('hidden', state.savedIds.length === 0);
    document.getElementById('mobileSavedBadge').textContent = state.savedIds.length;

    const cb = document.getElementById('navCompareBadge');
    cb.textContent = state.compareIds.length;
    cb.classList.toggle('hidden', state.compareIds.length === 0);
    document.getElementById('mobileCompareBadge').textContent = state.compareIds.length;

    ['explore', 'saved', 'compare', 'portfolio', 'partner'].forEach((v) => {
      document.getElementById(`view-${v}`).classList.toggle('hidden', state.activeView !== v);
    });
  }

  function renderExplore() {
    const f = state.filters;
    document.getElementById('heroActiveCount').textContent = state.properties.filter((p) => p.status === 'Active').length;
    document.querySelectorAll('.intent-pill').forEach((btn) => {
      const active = btn.dataset.intent === f.intent;
      btn.className = `intent-pill px-3.5 py-1.5 rounded-lg text-xs sm:text-sm font-medium ${active ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600'}`;
    });
    document.querySelectorAll('.bhk-pill').forEach((btn) => {
      const active = btn.dataset.bhk === f.bhk;
      btn.className = `bhk-pill px-2.5 py-1 rounded-lg text-xs font-medium ${active ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600'}`;
    });

    document.getElementById('amenityFilterRow').innerHTML = ALL_AMENITIES.slice(0, 8).map((am) => `
      <button type="button" data-filter-amenity="${escapeHtml(am.name)}" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium border ${
        f.amenity === am.name ? 'bg-slate-900 text-amber-300 border-slate-900' : 'bg-white text-slate-600 border-slate-200'
      }"><i data-lucide="${am.icon}" class="w-3.5 h-3.5"></i><span>${escapeHtml(am.name)}</span></button>
    `).join('');

    const hasFilter = f.q || f.intent !== 'All' || f.type !== 'All' || f.sellerRole !== 'All' || f.bhk !== 'All' || f.city !== 'All' || f.readyOnly || f.amenity;
    document.getElementById('clearFiltersBtn').classList.toggle('hidden', !hasFilter);
    document.getElementById('resultsCountText').textContent = `Showing ${state.properties.length} properties`;

    const container = document.getElementById('listingsContainer');
    const empty = document.getElementById('emptyListingsState');
    if (state.properties.length === 0) {
      container.innerHTML = '';
      empty.classList.remove('hidden');
    } else {
      empty.classList.add('hidden');
      container.className = state.layoutMode === 'list' ? 'grid grid-cols-1 gap-5' : 'grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6';
      container.innerHTML = state.properties.map((p) => renderPropertyCard(p, state.layoutMode)).join('');
    }
    if (window.lucide) lucide.createIcons();
  }

  function renderSavedAndCompare() {
    const saved = state.properties.filter((p) => state.savedIds.includes(p.id));
    document.getElementById('savedGrid').innerHTML = saved.map((p) => renderPropertyCard(p, 'grid')).join('');
    document.getElementById('savedEmptyState').classList.toggle('hidden', saved.length > 0);

    const compared = state.properties.filter((p) => state.compareIds.includes(p.id));
    const wrap = document.getElementById('compareTableWrapper');
    document.getElementById('compareEmptyState').classList.toggle('hidden', compared.length > 0);
    wrap.classList.toggle('hidden', compared.length === 0);
    if (compared.length > 0) {
      wrap.innerHTML = `
        <table class="w-full text-left border-collapse min-w-[600px]">
          <thead><tr class="border-b border-slate-200 bg-slate-50">
            <th class="p-4 text-xs uppercase text-slate-400">Spec</th>
            ${compared.map((p) => `<th class="p-4 font-display text-base font-semibold">${escapeHtml(p.title)}</th>`).join('')}
          </tr></thead>
          <tbody class="divide-y divide-slate-100 text-sm">
            <tr><td class="p-4 text-xs text-slate-500">Price</td>${compared.map((p) => `<td class="p-4 font-bold">${formatINRPrice(p)}</td>`).join('')}</tr>
            <tr><td class="p-4 text-xs text-slate-500">Rate / sq.ft</td>${compared.map((p) => `<td class="p-4">${formatPricePerSqft(p)}</td>`).join('')}</tr>
            <tr><td class="p-4 text-xs text-slate-500">Location</td>${compared.map((p) => `<td class="p-4">${escapeHtml(p.locality)}, ${escapeHtml(p.city)}</td>`).join('')}</tr>
            <tr><td class="p-4 text-xs text-slate-500">Super Area</td>${compared.map((p) => `<td class="p-4">${Number(p.area).toLocaleString('en-IN')} sq.ft</td>`).join('')}</tr>
            <tr><td class="p-4 text-xs text-slate-500">RERA ID</td>${compared.map((p) => `<td class="p-4 font-mono text-xs text-emerald-700">${escapeHtml(p.reraId)}</td>`).join('')}</tr>
          </tbody>
        </table>
      `;
    }
    if (window.lucide) lucide.createIcons();
  }

  function renderPortfolioView() {
    const props = state.portfolioProperties;
    const primary = props[0];
    if (!primary) {
      document.getElementById('portfolioHeaderCard').innerHTML = `<h1 class="font-display text-2xl">No active listings found for this partner.</h1>`;
      document.getElementById('portfolioGrid').innerHTML = '';
      return;
    }
    const shareUrl = `${window.location.origin}${window.location.pathname}?partner=${encodeURIComponent(primary.sellerSlug)}`;
    document.getElementById('portfolioWhatsAppBtn').classList.toggle('hidden', !!primary.isSample);
    document.getElementById('portfolioWhatsAppBtn').href = buildWhatsAppUrl(primary.sellerPhone, `Hi ${primary.sellerName}, I viewed your property catalog on ${APP_NAME} (${shareUrl}).`);
    document.getElementById('portfolioHeaderCard').innerHTML = `
      <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-400/20 text-amber-300">${escapeHtml(primary.sellerRole)} · RERA: ${escapeHtml(primary.reraId)}</span>
          <h1 class="font-display text-3xl font-semibold mt-2">${escapeHtml(primary.sellerName)}</h1>
          <p class="text-xs text-slate-300 mt-1">Shareable URL: <span class="font-mono text-amber-300">${escapeHtml(shareUrl)}</span></p>
        </div>
        <div class="text-sm text-slate-200">${props.length} Active Listings</div>
      </div>
    `;
    document.getElementById('portfolioGrid').innerHTML = props.map((p) => renderPropertyCard(p, 'grid')).join('');
    if (window.lucide) lucide.createIcons();
  }

  function renderPartnerStudio() {
    const gate = document.getElementById('partnerAuthGate');
    const ws = document.getElementById('partnerWorkspace');
    if (!state.partner) {
      gate.classList.remove('hidden');
      ws.classList.add('hidden');
      if (window.lucide) lucide.createIcons();
      return;
    }

    gate.classList.add('hidden');
    ws.classList.remove('hidden');

    document.getElementById('partnerBadgeRole').textContent = `${state.partner.role} · RERA ${state.partner.rera_id}`;
    document.getElementById('partnerAgencyHeading').textContent = state.partner.agency_name;
    document.getElementById('partnerMetaLine').textContent = `${state.partner.email} · ${state.partner.phone}`;

    document.getElementById('kpiListings').textContent = state.myProperties.filter((p) => p.status === 'Active').length;
    document.getElementById('kpiViews').textContent = state.myProperties.reduce((s, p) => s + (p.views || 0), 0).toLocaleString('en-IN');
    document.getElementById('kpiLeads').textContent = state.myLeads.length;
    document.getElementById('studioLeadsBadge').textContent = state.myLeads.length;
    const totalCr = state.myProperties.reduce((s, p) => s + (p.intent === 'Rent' ? 0 : (Number(p.priceLakhs) || 0) / 100), 0);
    document.getElementById('kpiValue').textContent = `₹${totalCr.toFixed(1)} Cr`;

    document.querySelectorAll('.studio-tab-btn').forEach((btn) => {
      const active = btn.dataset.studioTab === state.studioTab;
      btn.className = `studio-tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold ${active ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'}`;
    });
    ['inventory', 'publish', 'leads'].forEach((t) => {
      document.getElementById(`studio-${t}`).classList.toggle('hidden', state.studioTab !== t);
    });

    document.getElementById('studio-inventory').innerHTML = state.myProperties.length === 0
      ? `<div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">No properties yet. Click "Publish Listing" to add your first property.</div>`
      : state.myProperties.map((p) => `
        <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-sm">
          <div class="flex items-center gap-3.5 min-w-0">
            <img src="${escapeHtml(p.image)}" class="w-20 h-16 rounded-xl object-cover shrink-0" alt="" />
            <div class="min-w-0">
              <h3 class="font-semibold text-slate-900 text-sm truncate">${escapeHtml(p.title)}</h3>
              <p class="text-xs text-slate-500">${escapeHtml(p.locality)}, ${escapeHtml(p.city)} · <strong>${formatINRPrice(p)}</strong> · ${p.views} views</p>
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <select data-status-select="${p.id}" class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold">
              <option value="Active" ${p.status === 'Active' ? 'selected' : ''}>Active</option>
              <option value="Under Offer" ${p.status === 'Under Offer' ? 'selected' : ''}>Under Offer</option>
              <option value="Sold" ${p.status === 'Sold' ? 'selected' : ''}>Sold</option>
            </select>
            <button type="button" data-edit-prop="${p.id}" class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-medium">Edit</button>
            <button type="button" data-delete-prop="${p.id}" class="px-3 py-1.5 rounded-lg border border-rose-200 text-rose-700 text-xs font-medium">Delete</button>
          </div>
        </div>
      `).join('');

    document.getElementById('studio-leads').innerHTML = state.myLeads.length === 0
      ? `<div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">No buyer inquiries yet.</div>`
      : state.myLeads.map((l) => `
        <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-sm">
          <div>
            <p class="font-semibold text-slate-900 text-sm">${escapeHtml(l.buyer_name)} <span class="text-xs font-normal text-slate-500">(${escapeHtml(l.buyer_contact)})</span></p>
            <p class="text-xs text-slate-600 mt-0.5">${escapeHtml(l.property_title)} · ${escapeHtml(l.visit_type)} on <strong>${escapeHtml(l.visit_date)}</strong></p>
            ${l.message ? `<p class="text-xs text-slate-500 italic mt-1">"${escapeHtml(l.message)}"</p>` : ''}
          </div>
          <select data-lead-status="${l.id}" class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-semibold">
            <option value="New" ${l.status === 'New' ? 'selected' : ''}>New</option>
            <option value="Confirmed" ${l.status === 'Confirmed' ? 'selected' : ''}>Confirmed</option>
            <option value="Completed" ${l.status === 'Completed' ? 'selected' : ''}>Completed</option>
          </select>
        </div>
      `).join('');

    renderFormHelpers();
    if (window.lucide) lucide.createIcons();
  }

  function renderFormHelpers() {
    document.getElementById('formAmenitiesGrid').innerHTML = ALL_AMENITIES.map((am) => `
      <button type="button" data-form-amenity="${escapeHtml(am.name)}" class="px-3 py-1.5 rounded-xl text-xs font-medium border ${
        state.formSelectedAmenities.includes(am.name) ? 'bg-slate-900 text-amber-300 border-slate-900' : 'bg-slate-50 text-slate-600 border-slate-200'
      }">${escapeHtml(am.name)}</button>
    `).join('');

    document.getElementById('photoPresetGrid').innerHTML = PHOTO_GALLERY.map((ph) => `
      <button type="button" data-pick-photo="${ph.id}" class="rounded-xl overflow-hidden aspect-[4/3] border-2 ${state.formSelectedPhoto === ph.src ? 'border-amber-500' : 'border-transparent'}">
        <img src="${ph.src}" alt="${escapeHtml(ph.label)}" class="w-full h-full object-cover" />
      </button>
    `).join('');
  }

  // =========================================================================
  // PROPERTY MODAL (AJAX fetch single + EMI + Live Visit Submit)
  // =========================================================================
  async function openPropertyModal(propId) {
    try {
      const res = await apiRequest(`api/properties?id=${encodeURIComponent(propId)}`);
      const prop = res.property;
      const isRent = prop.intent === 'Rent';

      document.getElementById('modalBody').innerHTML = `
        <div class="relative h-64 sm:h-80 bg-slate-900">
          <img src="${escapeHtml(prop.image)}" class="w-full h-full object-cover" alt="" />
          <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/30 to-transparent"></div>
          <div class="absolute bottom-5 left-5 right-5 flex flex-col sm:flex-row sm:items-end justify-between text-white gap-2">
            <div>
              <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-500">${escapeHtml(prop.intent)}</span>
              <span class="ml-1 px-2.5 py-0.5 rounded-full text-xs bg-emerald-500/30 text-emerald-100">RERA: ${escapeHtml(prop.reraId)}</span>
              <h2 class="font-display text-2xl sm:text-3xl font-semibold mt-2">${escapeHtml(prop.title)}</h2>
              <p class="text-sm text-slate-200">${escapeHtml(prop.locality)}, ${escapeHtml(prop.city)}</p>
            </div>
            <div class="sm:text-right">
              <p class="text-2xl sm:text-3xl font-bold">${formatINRPrice(prop)}</p>
              <p class="text-xs text-slate-300">${formatPricePerSqft(prop)}</p>
            </div>
          </div>
        </div>
        <div class="p-5 sm:p-8 grid grid-cols-1 lg:grid-cols-12 gap-7">
          <div class="lg:col-span-7 space-y-5">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
              <div class="bg-slate-50 rounded-xl p-3"><p class="text-[11px] text-slate-400">Config</p><p class="text-sm font-bold">${prop.bhk ? `${prop.bhk} BHK` : escapeHtml(prop.type)}</p></div>
              <div class="bg-slate-50 rounded-xl p-3"><p class="text-[11px] text-slate-400">Area</p><p class="text-sm font-bold">${Number(prop.area).toLocaleString('en-IN')} sq.ft</p></div>
              <div class="bg-slate-50 rounded-xl p-3"><p class="text-[11px] text-slate-400">Possession</p><p class="text-sm font-bold">${escapeHtml(prop.possession)}</p></div>
              <div class="bg-slate-50 rounded-xl p-3"><p class="text-[11px] text-slate-400">Views</p><p class="text-sm font-bold">${prop.views}</p></div>
            </div>
            <p class="text-sm text-slate-600 leading-relaxed">${escapeHtml(prop.description)}</p>
            <div>
              <h3 class="text-sm font-semibold text-slate-900 mb-2">Facilities &amp; Amenities</h3>
              <div class="flex flex-wrap gap-2">${(prop.amenities || []).map((a) => `<span class="px-3 py-1 rounded-lg bg-slate-100 text-xs font-medium text-slate-700">${escapeHtml(a)}</span>`).join('')}</div>
            </div>
            ${!isRent ? `
              <div class="bg-slate-50 rounded-2xl border border-slate-200 p-4">
                <h3 class="text-sm font-semibold text-slate-900 mb-3">Home Loan EMI Planner</h3>
                <div class="grid grid-cols-3 gap-3 mb-3 text-xs">
                  <div><label>Down: <strong id="emiDownVal">20%</strong></label><input id="emiDownSlider" type="range" min="10" max="60" step="5" value="20" class="w-full" /></div>
                  <div><label>Rate: <strong id="emiRateVal">8.5%</strong></label><input id="emiRateSlider" type="range" min="7" max="12" step="0.1" value="8.5" class="w-full" /></div>
                  <div><label>Years: <strong id="emiTenureVal">20</strong></label><input id="emiTenureSlider" type="range" min="5" max="30" step="1" value="20" class="w-full" /></div>
                </div>
                <p class="text-xl font-bold text-slate-900" id="emiMonthlyOutput">₹0/mo</p>
              </div>
            ` : ''}
          </div>
          <div class="lg:col-span-5">
            <div class="bg-stonebase rounded-2xl border border-slate-200 p-5 space-y-4">
              <div>
                <p class="text-[11px] uppercase font-semibold text-amber-700">${escapeHtml(prop.sellerRole)}</p>
                <h4 class="font-semibold text-slate-900">${escapeHtml(prop.sellerName)}</h4>
              </div>
              ${prop.isSample ? '<p class="text-xs text-amber-800 bg-amber-50 rounded-xl p-3">Sample listing for demonstration. It is not a real property.</p>' : ''}
              <div class="grid grid-cols-2 gap-2">
                <a ${prop.isSample ? 'hidden' : ''} href="${buildWhatsAppUrl(prop.sellerPhone, `Hi ${prop.sellerName}, I am interested in "${prop.title}" (${formatINRPrice(prop)}) on ${APP_NAME}.`)}" target="_blank" rel="noopener noreferrer" class="py-2 px-3 rounded-xl bg-emerald-600 text-white text-xs font-semibold text-center">WhatsApp Now</a>
                <button type="button" data-open-portfolio="${escapeHtml(prop.sellerSlug)}" class="py-2 px-3 rounded-xl bg-white border border-slate-200 text-xs font-semibold text-slate-800">View Catalog</button>
              </div>
              <form id="visitBookingForm" ${prop.isSample ? 'hidden' : ''} class="space-y-3 pt-2 border-t border-slate-200">
                <h4 class="text-sm font-semibold text-slate-900">Schedule a Private Tour</h4>
                <input id="vBuyerName" type="text" required placeholder="Your Full Name" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-sm" />
                <input id="vBuyerContact" type="text" required placeholder="Phone or Email" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-sm" />
                <div class="grid grid-cols-2 gap-2">
                  <input id="vDate" type="date" required value="${new Date(Date.now() + 86400000 * 2).toISOString().slice(0, 10)}" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs" />
                  <select id="vType" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 bg-white text-xs">
                    <option value="In-Person Site Visit">In-Person Visit</option>
                    <option value="Live Video Tour">Live Video Tour</option>
                  </select>
                </div>
                <textarea id="vMessage" rows="2" placeholder="Message (optional)" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs"></textarea>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-slate-900 text-white text-sm font-semibold">Confirm Site Visit</button>
              </form>
            </div>
          </div>
        </div>
      `;

      document.getElementById('propertyModal').classList.remove('hidden');

      if (!isRent) {
        const calc = () => {
          const d = Number(document.getElementById('emiDownSlider').value);
          const r = Number(document.getElementById('emiRateSlider').value);
          const y = Number(document.getElementById('emiTenureSlider').value);
          document.getElementById('emiDownVal').textContent = `${d}%`;
          document.getElementById('emiRateVal').textContent = `${r.toFixed(1)}%`;
          document.getElementById('emiTenureVal').textContent = `${y}`;
          const principal = (Number(prop.priceLakhs) || 0) * 100000 * (1 - d / 100);
          const mr = r / 12 / 100;
          const n = y * 12;
          const emi = mr > 0 ? (principal * mr * Math.pow(1 + mr, n)) / (Math.pow(1 + mr, n) - 1) : principal / Math.max(n, 1);
          document.getElementById('emiMonthlyOutput').textContent = `₹${Math.round(emi).toLocaleString('en-IN')}/mo`;
        };
        ['emiDownSlider', 'emiRateSlider', 'emiTenureSlider'].forEach((id) => document.getElementById(id).addEventListener('input', calc));
        calc();
      }

      document.getElementById('visitBookingForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          await apiRequest('api/inquiries', {
            method: 'POST',
            body: JSON.stringify({
              property_id: prop.id,
              buyer_name: document.getElementById('vBuyerName').value.trim(),
              buyer_contact: document.getElementById('vBuyerContact').value.trim(),
              visit_date: document.getElementById('vDate').value,
              visit_type: document.getElementById('vType').value,
              message: document.getElementById('vMessage').value.trim(),
            }),
          });
          document.getElementById('propertyModal').classList.add('hidden');
          showToast('Site visit request sent directly to the partner!');
        } catch (err) {
          showToast(err.message, 'error');
        }
      });

      if (window.lucide) lucide.createIcons();
    } catch (err) {
      showToast(err.message, 'error');
    }
  }

  // =========================================================================
  // EVENT BINDINGS
  // =========================================================================
  function bindEvents() {
    let searchTimer = null;
    document.getElementById('searchQueryInput').addEventListener('input', (e) => {
      state.filters.q = e.target.value;
      clearTimeout(searchTimer);
      searchTimer = setTimeout(() => fetchMarketplaceProperties(), 220);
    });

    ['filterTypeSelect', 'filterSellerSelect', 'filterCitySelect', 'sortSelect'].forEach((id) => {
      document.getElementById(id).addEventListener('change', (e) => {
        const keyMap = { filterTypeSelect: 'type', filterSellerSelect: 'sellerRole', filterCitySelect: 'city', sortSelect: 'sort' };
        state.filters[keyMap[id]] = e.target.value;
        fetchMarketplaceProperties();
      });
    });

    document.getElementById('filterReadyToggle').addEventListener('change', (e) => {
      state.filters.readyOnly = e.target.checked;
      fetchMarketplaceProperties();
    });

    document.querySelectorAll('.intent-pill').forEach((btn) => btn.addEventListener('click', () => {
      state.filters.intent = btn.dataset.intent;
      fetchMarketplaceProperties();
    }));

    document.querySelectorAll('.bhk-pill').forEach((btn) => btn.addEventListener('click', () => {
      state.filters.bhk = btn.dataset.bhk;
      fetchMarketplaceProperties();
    }));

    const resetFilters = () => {
      state.filters = { q: '', intent: 'All', type: 'All', sellerRole: 'All', bhk: 'All', city: 'All', readyOnly: false, amenity: '', sort: 'featured' };
      document.getElementById('searchQueryInput').value = '';
      document.getElementById('filterTypeSelect').value = 'All';
      document.getElementById('filterSellerSelect').value = 'All';
      document.getElementById('filterCitySelect').value = 'All';
      document.getElementById('filterReadyToggle').checked = false;
      document.getElementById('sortSelect').value = 'featured';
      fetchMarketplaceProperties();
    };
    document.getElementById('clearFiltersBtn').addEventListener('click', resetFilters);
    document.getElementById('emptyResetBtn').addEventListener('click', resetFilters);
    document.getElementById('heroResetBtn').addEventListener('click', resetFilters);

    document.getElementById('layoutGridBtn').addEventListener('click', () => { state.layoutMode = 'grid'; renderExplore(); });
    document.getElementById('layoutListBtn').addEventListener('click', () => { state.layoutMode = 'list'; renderExplore(); });

    // Navigation
    document.querySelectorAll('[data-nav]').forEach((btn) => btn.addEventListener('click', async () => {
      state.activeView = btn.dataset.nav;
      document.getElementById('mobileMenu').classList.add('hidden');
      renderNavigation();
      if (state.activeView === 'explore') await fetchMarketplaceProperties();
      if (state.activeView === 'saved' || state.activeView === 'compare') renderSavedAndCompare();
      if (state.activeView === 'partner') await fetchPartnerWorkspaceData();
    }));

    document.getElementById('brandHomeBtn').addEventListener('click', () => {
      state.activeView = 'explore';
      renderNavigation();
      fetchMarketplaceProperties();
    });

    document.getElementById('headerListPropertyBtn').addEventListener('click', async () => {
      state.activeView = 'partner';
      state.studioTab = 'publish';
      renderNavigation();
      await fetchPartnerWorkspaceData();
    });

    document.getElementById('mobileMenuBtn').addEventListener('click', () => {
      document.getElementById('mobileMenu').classList.toggle('hidden');
    });

    document.getElementById('savedBackToExploreBtn').addEventListener('click', () => { state.activeView = 'explore'; renderNavigation(); });
    document.getElementById('compareBackToExploreBtn').addEventListener('click', () => { state.activeView = 'explore'; renderNavigation(); });
    document.getElementById('portfolioBackBtn').addEventListener('click', () => { state.activeView = 'explore'; renderNavigation(); fetchMarketplaceProperties(); });
    document.getElementById('clearCompareBtn').addEventListener('click', () => { state.compareIds = []; saveLocalList('avasa_compare_ids', []); renderNavigation(); renderSavedAndCompare(); });

    document.getElementById('copyPortfolioUrlBtn').addEventListener('click', () => {
      const shareUrl = `${window.location.origin}${window.location.pathname}?partner=${encodeURIComponent(state.portfolioSlug)}`;
      navigator.clipboard?.writeText(shareUrl).then(() => showToast('Catalog link copied!'));
    });

    document.getElementById('openOwnPortfolioBtn').addEventListener('click', () => {
      if (!state.partner) return;
      state.activeView = 'portfolio';
      renderNavigation();
      fetchPortfolio(state.partner.slug);
    });

    // Auth Tabs & Forms
    document.getElementById('authTabLogin').addEventListener('click', () => {
      document.getElementById('loginForm').classList.remove('hidden');
      document.getElementById('registerForm').classList.add('hidden');
      document.getElementById('authTabLogin').className = 'flex-1 py-2 rounded-lg text-xs font-semibold bg-white text-slate-900 shadow-sm';
      document.getElementById('authTabRegister').className = 'flex-1 py-2 rounded-lg text-xs font-semibold text-slate-600';
    });
    document.getElementById('authTabRegister').addEventListener('click', () => {
      document.getElementById('registerForm').classList.remove('hidden');
      document.getElementById('loginForm').classList.add('hidden');
      document.getElementById('authTabRegister').className = 'flex-1 py-2 rounded-lg text-xs font-semibold bg-white text-slate-900 shadow-sm';
      document.getElementById('authTabLogin').className = 'flex-1 py-2 rounded-lg text-xs font-semibold text-slate-600';
    });

    document.getElementById('loginForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        const res = await apiRequest('api/auth?action=login', {
          method: 'POST',
          body: JSON.stringify({
            email: document.getElementById('loginEmail').value.trim(),
            password: document.getElementById('loginPassword').value,
          }),
        });
        state.partner = res.partner;
        showToast(`Welcome back, ${state.partner.agency_name}!`);
        await fetchPartnerWorkspaceData();
      } catch (err) {
        showToast(err.message, 'error');
      }
    });

    document.getElementById('registerForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        const res = await apiRequest('api/auth?action=register', {
          method: 'POST',
          body: JSON.stringify({
            role: document.getElementById('regRole').value,
            rera_id: document.getElementById('regRera').value.trim(),
            agency_name: document.getElementById('regAgency').value.trim(),
            email: document.getElementById('regEmail').value.trim(),
            phone: document.getElementById('regPhone').value.trim(),
            password: document.getElementById('regPassword').value,
          }),
        });
        state.partner = res.partner;
        showToast('Partner account created! You can now publish listings.');
        await fetchPartnerWorkspaceData();
      } catch (err) {
        showToast(err.message, 'error');
      }
    });

    document.getElementById('logoutPartnerBtn').addEventListener('click', async () => {
      await apiRequest('api/auth?action=logout', { method: 'POST' });
      state.partner = null;
      showToast('Signed out of Partner Studio.', 'info');
      renderPartnerStudio();
    });

    document.querySelectorAll('.studio-tab-btn').forEach((btn) => btn.addEventListener('click', () => {
      state.studioTab = btn.dataset.studioTab;
      renderPartnerStudio();
    }));

    document.getElementById('fIntent').addEventListener('change', (e) => {
      document.getElementById('fPriceLabel').textContent = e.target.value === 'Rent' ? 'Monthly Rent (₹ / month) *' : 'Price (₹ Lakhs) *';
    });

    // Publish / Update Listing with FormData (supports real file uploads)
    document.getElementById('listingForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const editId = document.getElementById('editPropertyId').value;
      const fd = new FormData();
      if (editId) fd.append('id', editId);
      fd.append('title', document.getElementById('fTitle').value.trim());
      fd.append('intent', document.getElementById('fIntent').value);
      fd.append('type', document.getElementById('fType').value);
      fd.append('city', document.getElementById('fCity').value.trim());
      fd.append('locality', document.getElementById('fLocality').value.trim());
      fd.append('price', document.getElementById('fPrice').value);
      fd.append('area', document.getElementById('fArea').value);
      fd.append('bhk', document.getElementById('fBhk').value);
      fd.append('baths', document.getElementById('fBaths').value);
      fd.append('possession', document.getElementById('fPossession').value);
      fd.append('rera_id', document.getElementById('fReraId').value.trim());
      fd.append('description', document.getElementById('fDescription').value.trim());
      fd.append('amenities', JSON.stringify(state.formSelectedAmenities));
      fd.append('preset_image', state.formSelectedPhoto);

      const fileInput = document.getElementById('fPhotoFile');
      if (fileInput.files?.[0]) {
        fd.append('photo', await shrinkPhoto(fileInput.files[0]));
      }

      try {
        const endpoint = editId ? 'api/properties?action=update' : 'api/properties';
        await apiRequest(endpoint, { method: 'POST', body: fd });
        document.getElementById('listingForm').reset();
        document.getElementById('editPropertyId').value = '';
        document.getElementById('cancelEditBtn').classList.add('hidden');
        document.getElementById('formHeading').textContent = 'Publish New Property';
        state.studioTab = 'inventory';
        showToast(editId ? 'Listing updated in database!' : 'Property published to live marketplace!');
        await Promise.all([fetchPartnerWorkspaceData(), fetchMarketplaceProperties()]);
      } catch (err) {
        showToast(err.message, 'error');
      }
    });

    document.getElementById('cancelEditBtn').addEventListener('click', () => {
      document.getElementById('listingForm').reset();
      document.getElementById('editPropertyId').value = '';
      document.getElementById('cancelEditBtn').classList.add('hidden');
      document.getElementById('formHeading').textContent = 'Publish New Property';
      state.studioTab = 'inventory';
      renderPartnerStudio();
    });

    // Modal close
    document.getElementById('closeModalBtn').addEventListener('click', () => document.getElementById('propertyModal').classList.add('hidden'));
    document.getElementById('modalBackdrop').addEventListener('click', () => document.getElementById('propertyModal').classList.add('hidden'));

    // Delegated clicks
    document.body.addEventListener('click', async (e) => {
      const openPortfolio = e.target.closest('[data-open-portfolio]');
      if (openPortfolio) {
        e.stopPropagation();
        document.getElementById('propertyModal').classList.add('hidden');
        state.activeView = 'portfolio';
        renderNavigation();
        await fetchPortfolio(openPortfolio.dataset.openPortfolio);
        return;
      }

      const openProp = e.target.closest('[data-open-prop]');
      if (openProp) {
        await openPropertyModal(openProp.dataset.openProp);
        return;
      }

      const saveBtn = e.target.closest('[data-toggle-save]');
      if (saveBtn) {
        const id = Number(saveBtn.dataset.toggleSave);
        const idx = state.savedIds.indexOf(id);
        if (idx >= 0) state.savedIds.splice(idx, 1);
        else state.savedIds.push(id);
        saveLocalList('avasa_saved_ids', state.savedIds);
        renderNavigation();
        renderExplore();
        renderSavedAndCompare();
        return;
      }

      const cmpBtn = e.target.closest('[data-toggle-compare]');
      if (cmpBtn) {
        const id = Number(cmpBtn.dataset.toggleCompare);
        const idx = state.compareIds.indexOf(id);
        if (idx >= 0) state.compareIds.splice(idx, 1);
        else if (state.compareIds.length < 3) state.compareIds.push(id);
        else showToast('Max 3 properties in comparison.', 'error');
        saveLocalList('avasa_compare_ids', state.compareIds);
        renderNavigation();
        renderExplore();
        renderSavedAndCompare();
        return;
      }

      const amFilter = e.target.closest('[data-filter-amenity]');
      if (amFilter) {
        const val = amFilter.dataset.filterAmenity;
        state.filters.amenity = state.filters.amenity === val ? '' : val;
        fetchMarketplaceProperties();
        return;
      }

      const formAm = e.target.closest('[data-form-amenity]');
      if (formAm) {
        const val = formAm.dataset.formAmenity;
        const idx = state.formSelectedAmenities.indexOf(val);
        if (idx >= 0) state.formSelectedAmenities.splice(idx, 1);
        else state.formSelectedAmenities.push(val);
        renderFormHelpers();
        return;
      }

      const pickPhoto = e.target.closest('[data-pick-photo]');
      if (pickPhoto) {
        const found = PHOTO_GALLERY.find((x) => x.id === pickPhoto.dataset.pickPhoto);
        if (found) {
          state.formSelectedPhoto = found.src;
          renderFormHelpers();
        }
        return;
      }

      const editBtn = e.target.closest('[data-edit-prop]');
      if (editBtn) {
        const p = state.myProperties.find((x) => x.id === Number(editBtn.dataset.editProp));
        if (!p) return;
        document.getElementById('editPropertyId').value = p.id;
        document.getElementById('fTitle').value = p.title;
        document.getElementById('fIntent').value = p.intent;
        document.getElementById('fType').value = p.type;
        document.getElementById('fCity').value = p.city;
        document.getElementById('fLocality').value = p.locality;
        document.getElementById('fPrice').value = p.intent === 'Rent' ? p.priceMonthly : p.priceLakhs;
        document.getElementById('fArea').value = p.area;
        document.getElementById('fBhk').value = p.bhk;
        document.getElementById('fBaths').value = p.baths;
        document.getElementById('fPossession').value = p.possession;
        document.getElementById('fReraId').value = p.reraId;
        document.getElementById('fDescription').value = p.description;
        state.formSelectedAmenities = [...(p.amenities || [])];
        state.formSelectedPhoto = p.image;
        document.getElementById('formHeading').textContent = 'Edit Property Listing';
        document.getElementById('cancelEditBtn').classList.remove('hidden');
        state.studioTab = 'publish';
        renderPartnerStudio();
        return;
      }

      const delBtn = e.target.closest('[data-delete-prop]');
      if (delBtn) {
        try {
          await apiRequest(`api/properties?id=${encodeURIComponent(delBtn.dataset.deleteProp)}`, { method: 'DELETE' });
          showToast('Listing deleted.', 'info');
          await Promise.all([fetchPartnerWorkspaceData(), fetchMarketplaceProperties()]);
        } catch (err) {
          showToast(err.message, 'error');
        }
      }
    });

    // Delegated status changes
    document.body.addEventListener('change', async (e) => {
      const propStatus = e.target.closest('[data-status-select]');
      if (propStatus) {
        try {
          await apiRequest('api/properties', {
            method: 'PATCH',
            body: JSON.stringify({ id: Number(propStatus.dataset.statusSelect), status: propStatus.value }),
          });
          showToast(`Listing marked as ${propStatus.value}`);
          await fetchMarketplaceProperties();
        } catch (err) {
          showToast(err.message, 'error');
        }
        return;
      }
      const leadStatus = e.target.closest('[data-lead-status]');
      if (leadStatus) {
        try {
          await apiRequest('api/inquiries', {
            method: 'PATCH',
            body: JSON.stringify({ id: Number(leadStatus.dataset.leadStatus), status: leadStatus.value }),
          });
          showToast(`Lead marked as ${leadStatus.value}`);
        } catch (err) {
          showToast(err.message, 'error');
        }
      }
    });
  }

  // Boot
  (async () => {
    bindEvents();
    await loadSession();
    renderNavigation();
    if (INITIAL_PARTNER_SLUG) {
      await fetchPortfolio(INITIAL_PARTNER_SLUG);
    } else {
      await fetchMarketplaceProperties();
    }
  })();
})();
