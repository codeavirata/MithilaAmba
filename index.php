<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/helpers.php';

// Ensure DB is initialized and secure session + CSRF token are active
getDB();
$csrfToken = getCsrfToken();
$initialPartnerSlug = isset($_GET['partner']) ? trim((string)$_GET['partner']) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
  <meta name="initial-partner" content="<?= htmlspecialchars($initialPartnerSlug, ENT_QUOTES, 'UTF-8') ?>" />
  <title>Avasa Estates — Real Estate Marketplace &amp; Builder/Broker Portal</title>
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <script src="https://unpkg.com/lucide@0.460.0/dist/umd/lucide.min.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="assets/css/style.css" />
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['Inter', 'system-ui', '-apple-system', 'sans-serif'],
            serif: ['Playfair Display', 'Georgia', 'serif'],
          },
          colors: {
            stonebase: '#F8F7F4',
            obsidian: '#0F172A',
          },
        },
      },
    };
  </script>
</head>
<body class="min-h-screen flex flex-col antialiased selection:bg-amber-100 selection:text-slate-900">

  <!-- TOP NAVIGATION -->
  <header class="sticky top-0 z-40 glass-panel border-b border-slate-200/80">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="flex items-center justify-between h-16 gap-3">
        <button id="brandHomeBtn" type="button" class="flex items-center gap-2.5 text-left group focus:outline-none">
          <div class="w-9 h-9 rounded-xl bg-slate-900 text-amber-400 flex items-center justify-center shadow-sm group-hover:bg-slate-800 transition-colors">
            <i data-lucide="landmark" class="w-5 h-5"></i>
          </div>
          <div class="leading-tight">
            <span class="font-display text-lg font-bold tracking-tight text-slate-900 block">AVASA</span>
            <span class="text-[10px] uppercase tracking-[0.18em] text-slate-500 font-medium block -mt-0.5">Estates &amp; Residences</span>
          </div>
        </button>

        <nav class="hidden md:flex items-center gap-1 bg-slate-100/90 p-1 rounded-xl border border-slate-200/60" aria-label="Main navigation">
          <button type="button" data-nav="explore" class="nav-btn px-3.5 py-1.5 rounded-lg text-sm font-medium transition-all flex items-center gap-1.5">
            <i data-lucide="compass" class="w-4 h-4"></i>
            <span>Explore</span>
          </button>
          <button type="button" data-nav="saved" class="nav-btn px-3.5 py-1.5 rounded-lg text-sm font-medium transition-all flex items-center gap-1.5">
            <i data-lucide="heart" class="w-4 h-4"></i>
            <span>Saved</span>
            <span id="navSavedBadge" class="hidden ml-0.5 px-1.5 py-0.5 text-[11px] font-semibold rounded-full bg-amber-100 text-amber-800">0</span>
          </button>
          <button type="button" data-nav="compare" class="nav-btn px-3.5 py-1.5 rounded-lg text-sm font-medium transition-all flex items-center gap-1.5">
            <i data-lucide="scale" class="w-4 h-4"></i>
            <span>Compare</span>
            <span id="navCompareBadge" class="hidden ml-0.5 px-1.5 py-0.5 text-[11px] font-semibold rounded-full bg-slate-900 text-white">0</span>
          </button>
          <button type="button" data-nav="partner" class="nav-btn px-3.5 py-1.5 rounded-lg text-sm font-medium transition-all flex items-center gap-1.5">
            <i data-lucide="building-2" class="w-4 h-4"></i>
            <span>Builder &amp; Broker Studio</span>
          </button>
        </nav>

        <div class="flex items-center gap-2">
          <button id="headerListPropertyBtn" type="button" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-medium shadow-sm transition-all">
            <i data-lucide="plus-circle" class="w-4 h-4 text-amber-400"></i>
            <span class="hidden sm:inline">List Property</span>
            <span class="sm:hidden">List</span>
          </button>
          <button id="mobileMenuBtn" type="button" class="md:hidden p-2 rounded-xl border border-slate-200 bg-white text-slate-700" aria-label="Toggle Menu">
            <i data-lucide="menu" class="w-5 h-5"></i>
          </button>
        </div>
      </div>

      <div id="mobileMenu" class="hidden md:hidden pb-3 pt-1 border-t border-slate-200/70 space-y-1">
        <button type="button" data-nav="explore" class="w-full flex items-center justify-between px-3 py-2 rounded-lg text-sm font-medium text-slate-700 hover:bg-slate-100">
          <span class="flex items-center gap-2"><i data-lucide="compass" class="w-4 h-4"></i> Explore Marketplace</span>
        </button>
        <button type="button" data-nav="saved" class="w-full flex items-center justify-between px-3 py-2 rounded-lg text-sm font-medium text-slate-700 hover:bg-slate-100">
          <span class="flex items-center gap-2"><i data-lucide="heart" class="w-4 h-4"></i> Saved Properties</span>
          <span id="mobileSavedBadge" class="text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">0</span>
        </button>
        <button type="button" data-nav="compare" class="w-full flex items-center justify-between px-3 py-2 rounded-lg text-sm font-medium text-slate-700 hover:bg-slate-100">
          <span class="flex items-center gap-2"><i data-lucide="scale" class="w-4 h-4"></i> Compare Properties</span>
          <span id="mobileCompareBadge" class="text-xs font-semibold px-2 py-0.5 rounded-full bg-slate-200 text-slate-800">0</span>
        </button>
        <button type="button" data-nav="partner" class="w-full flex items-center justify-between px-3 py-2 rounded-lg text-sm font-medium text-slate-700 hover:bg-slate-100">
          <span class="flex items-center gap-2"><i data-lucide="building-2" class="w-4 h-4"></i> Builder &amp; Broker Studio</span>
        </button>
      </div>
    </div>
  </header>

  <main class="flex-1">

    <!-- ==================== VIEW 1: EXPLORE MARKETPLACE ==================== -->
    <section id="view-explore" class="block">
      <div class="relative overflow-hidden bg-slate-900">
        <img src="assets/images/opt_hero.jpg" alt="Luxury Contemporary Villa" class="absolute inset-0 w-full h-full object-cover object-center opacity-75" />
        <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-900/55 to-slate-950/40"></div>

        <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-12 pb-16 sm:pt-16 sm:pb-20">
          <div class="max-w-3xl">
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 backdrop-blur-md border border-white/20 text-amber-200 text-xs font-medium tracking-wide mb-4">
              <i data-lucide="shield-check" class="w-3.5 h-3.5 text-amber-300"></i>
              <span>100% RERA-Verified Builders &amp; Certified Brokers</span>
            </div>
            <h1 class="font-display text-3xl sm:text-5xl font-semibold text-white tracking-tight leading-[1.12]">
              Residences crafted for <span class="italic text-amber-300 font-normal">extraordinary</span> living.
            </h1>
            <p class="mt-3.5 text-slate-200 text-sm sm:text-base max-w-2xl leading-relaxed">
              Live PHP &amp; AJAX real-estate marketplace with direct developer launches, broker catalogs, EMI planning, and instant site visit scheduling.
            </p>
          </div>

          <!-- Floating Search Panel -->
          <div class="mt-8 bg-white rounded-2xl shadow-2xl border border-slate-200/80 p-3 sm:p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3 border-b border-slate-100">
              <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" data-intent="All" class="intent-pill px-3.5 py-1.5 rounded-lg text-xs sm:text-sm font-medium transition-all">All Listings</button>
                <button type="button" data-intent="Sale" class="intent-pill px-3.5 py-1.5 rounded-lg text-xs sm:text-sm font-medium transition-all">Buy</button>
                <button type="button" data-intent="Rent" class="intent-pill px-3.5 py-1.5 rounded-lg text-xs sm:text-sm font-medium transition-all">Rent</button>
                <button type="button" data-intent="New Launch" class="intent-pill px-3.5 py-1.5 rounded-lg text-xs sm:text-sm font-medium transition-all">New Projects</button>
              </div>
              <div class="hidden sm:flex items-center gap-3 text-xs text-slate-500">
                <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-emerald-500"></span><strong id="heroActiveCount" class="text-slate-800">0</strong> Live Properties</span>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5">
              <div class="lg:col-span-5 relative">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input id="searchQueryInput" type="text" placeholder="Search city, locality, project, builder, RERA ID..." class="w-full pl-10 pr-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-900/15 focus:border-slate-900 focus:bg-white" />
              </div>
              <div class="lg:col-span-3">
                <select id="filterTypeSelect" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-sm text-slate-800 focus:bg-white focus:border-slate-900 focus:outline-none">
                  <option value="All">All Property Types</option>
                  <option value="Apartment">Luxury Apartment</option>
                  <option value="Villa">Signature Villa</option>
                  <option value="Penthouse">Sky Penthouse</option>
                  <option value="Commercial">Grade-A Commercial</option>
                </select>
              </div>
              <div class="lg:col-span-2">
                <select id="filterSellerSelect" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-sm text-slate-800 focus:bg-white focus:border-slate-900 focus:outline-none">
                  <option value="All">All Sellers</option>
                  <option value="Builder">Builder Direct</option>
                  <option value="Broker">Verified Broker</option>
                </select>
              </div>
              <div class="lg:col-span-2">
                <button id="heroResetBtn" type="button" class="w-full h-full py-2.5 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-medium flex items-center justify-center gap-1.5">
                  <i data-lucide="sparkles" class="w-4 h-4 text-amber-400"></i>
                  <span>Browse All</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Marketplace Controls & Grid -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 mb-6 shadow-sm">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3">
              <div class="flex items-center gap-1 bg-slate-100 p-1 rounded-xl">
                <span class="text-xs font-medium text-slate-500 px-2">Config:</span>
                <button type="button" data-bhk="All" class="bhk-pill px-2.5 py-1 rounded-lg text-xs font-medium">Any</button>
                <button type="button" data-bhk="2" class="bhk-pill px-2.5 py-1 rounded-lg text-xs font-medium">2 BHK</button>
                <button type="button" data-bhk="3" class="bhk-pill px-2.5 py-1 rounded-lg text-xs font-medium">3 BHK</button>
                <button type="button" data-bhk="4" class="bhk-pill px-2.5 py-1 rounded-lg text-xs font-medium">4+ BHK</button>
              </div>

              <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer text-xs font-medium text-slate-700 select-none">
                <input id="filterReadyToggle" type="checkbox" class="rounded border-slate-300" />
                <span>Ready to Move Only</span>
              </label>

              <select id="filterCitySelect" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-medium text-slate-700 focus:outline-none">
                <option value="All">All Cities</option>
                <option value="Jaipur">Jaipur</option>
                <option value="Mumbai">Mumbai</option>
                <option value="Bengaluru">Bengaluru</option>
                <option value="Gurugram">Gurugram</option>
                <option value="Udaipur">Udaipur</option>
                <option value="Pune">Pune</option>
              </select>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
              <div class="flex items-center gap-2">
                <label for="sortSelect" class="text-xs text-slate-500 font-medium">Sort:</label>
                <select id="sortSelect" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800">
                  <option value="featured">Featured First</option>
                  <option value="newest">Newest Listed</option>
                  <option value="price-asc">Price: Low to High</option>
                  <option value="price-desc">Price: High to Low</option>
                  <option value="area-desc">Largest Area</option>
                </select>
              </div>
              <div class="flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200/60">
                <button id="layoutGridBtn" type="button" class="p-1.5 rounded-lg" title="Grid View"><i data-lucide="layout-grid" class="w-4 h-4"></i></button>
                <button id="layoutListBtn" type="button" class="p-1.5 rounded-lg" title="List View"><i data-lucide="list" class="w-4 h-4"></i></button>
              </div>
              <button id="clearFiltersBtn" type="button" class="hidden text-xs font-semibold text-amber-700 hover:text-amber-900 px-2.5 py-1.5 rounded-lg hover:bg-amber-50">Reset Filters</button>
            </div>
          </div>

          <div class="mt-3.5 pt-3 border-t border-slate-100 flex items-center gap-2 overflow-x-auto pb-1">
            <span class="text-[11px] uppercase tracking-wider font-semibold text-slate-400 shrink-0">Facilities:</span>
            <div id="amenityFilterRow" class="flex items-center gap-1.5"></div>
          </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-2 mb-5">
          <div>
            <h2 class="font-display text-2xl font-semibold text-slate-900">Curated Properties</h2>
            <p id="resultsCountText" class="text-sm text-slate-500 mt-0.5">Loading live listings...</p>
          </div>
        </div>

        <div id="listingsContainer" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6"></div>

        <div id="emptyListingsState" class="hidden bg-white rounded-2xl border border-slate-200 p-12 text-center">
          <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 flex items-center justify-center text-slate-400 mb-4">
            <i data-lucide="search-x" class="w-7 h-7"></i>
          </div>
          <h3 class="text-lg font-semibold text-slate-900">No matching properties found</h3>
          <p class="text-sm text-slate-500 mt-1">Try adjusting your filters or search query.</p>
          <button id="emptyResetBtn" type="button" class="mt-5 px-5 py-2.5 rounded-xl bg-slate-900 text-white text-sm font-medium">Show All Properties</button>
        </div>
      </div>
    </section>

    <!-- ==================== VIEW 2: SAVED ==================== -->
    <section id="view-saved" class="hidden max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="font-display text-3xl font-semibold text-slate-900">Shortlisted Residences</h1>
          <p class="text-sm text-slate-500 mt-1">Your saved properties across sessions.</p>
        </div>
        <button id="savedBackToExploreBtn" type="button" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-slate-200 bg-white text-sm font-medium text-slate-700">
          <i data-lucide="arrow-left" class="w-4 h-4"></i> Back
        </button>
      </div>
      <div id="savedGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6"></div>
      <div id="savedEmptyState" class="hidden bg-white rounded-2xl border border-slate-200 p-10 text-center">
        <p class="text-sm font-medium text-slate-800">No saved properties yet.</p>
      </div>
    </section>

    <!-- ==================== VIEW 3: COMPARE ==================== -->
    <section id="view-compare" class="hidden max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="font-display text-3xl font-semibold text-slate-900">Compare Properties</h1>
          <p class="text-sm text-slate-500 mt-1">Evaluate up to 3 properties side-by-side.</p>
        </div>
        <div class="flex gap-2">
          <button id="clearCompareBtn" type="button" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-600">Clear All</button>
          <button id="compareBackToExploreBtn" type="button" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-medium">Add Properties</button>
        </div>
      </div>
      <div id="compareTableWrapper" class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-x-auto"></div>
      <div id="compareEmptyState" class="hidden bg-white rounded-2xl border border-slate-200 p-12 text-center">
        <p class="text-sm text-slate-500">Select up to 3 properties using the Compare icon on any listing card.</p>
      </div>
    </section>

    <!-- ==================== VIEW 4: SHAREABLE PARTNER PORTFOLIO ==================== -->
    <section id="view-portfolio" class="hidden max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
      <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <button id="portfolioBackBtn" type="button" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700">
          <i data-lucide="arrow-left" class="w-4 h-4"></i> Back to Marketplace
        </button>
        <div class="flex flex-wrap items-center gap-2">
          <button id="copyPortfolioUrlBtn" type="button" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800">
            <i data-lucide="link" class="w-3.5 h-3.5 text-amber-600"></i> Copy Shareable Catalog URL
          </button>
          <a id="portfolioWhatsAppBtn" href="https://wa.me/" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-sm">
            <i data-lucide="message-circle" class="w-4 h-4"></i> Chat on WhatsApp
          </a>
        </div>
      </div>
      <div id="portfolioHeaderCard" class="bg-slate-900 text-white rounded-3xl p-6 sm:p-8 mb-6 relative overflow-hidden"></div>
      <div id="portfolioGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6"></div>
    </section>

    <!-- ==================== VIEW 5: BUILDER & BROKER PARTNER STUDIO ==================== -->
    <section id="view-partner" class="hidden max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

      <!-- Auth Gate (Shown when partner is not logged in) -->
      <div id="partnerAuthGate" class="max-w-xl mx-auto bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="text-center mb-6">
          <div class="w-12 h-12 mx-auto rounded-2xl bg-slate-900 text-amber-400 flex items-center justify-center mb-3">
            <i data-lucide="building-2" class="w-6 h-6"></i>
          </div>
          <h1 class="font-display text-2xl font-semibold text-slate-900">Builder &amp; Broker Partner Portal</h1>
          <p class="text-xs sm:text-sm text-slate-500 mt-1">Sign in or register your RERA-verified account to publish listings and manage buyer site visits.</p>
        </div>

        <div class="flex bg-slate-100 p-1 rounded-xl mb-5">
          <button id="authTabLogin" type="button" class="flex-1 py-2 rounded-lg text-xs font-semibold bg-white text-slate-900 shadow-sm">Sign In</button>
          <button id="authTabRegister" type="button" class="flex-1 py-2 rounded-lg text-xs font-semibold text-slate-600">Create Partner Account</button>
        </div>

        <!-- Login Form -->
        <form id="loginForm" class="space-y-3.5">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Email Address</label>
            <input id="loginEmail" type="email" required value="builder@avasaestates.in" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:bg-white focus:border-slate-900 focus:outline-none" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Password</label>
            <input id="loginPassword" type="password" required value="Demo@1234" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:bg-white focus:border-slate-900 focus:outline-none" />
          </div>
          <button type="submit" class="w-full py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold">Sign In to Studio</button>
          <div class="bg-amber-50 border border-amber-200/80 rounded-xl p-3 text-xs text-amber-900">
            <strong>Demo Accounts (Password: <code>Demo@1234</code>):</strong><br />
            Builder: <code>builder@avasaestates.in</code> · Broker: <code>broker@avasaestates.in</code>
          </div>
        </form>

        <!-- Register Form -->
        <form id="registerForm" class="hidden space-y-3">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Account Role *</label>
              <select id="regRole" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                <option value="Builder">Builder / Developer</option>
                <option value="Broker">Verified Broker</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">RERA Registration ID *</label>
              <input id="regRera" type="text" required placeholder="e.g. RAJ/P/2026/2841" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Builder / Agency Name *</label>
            <input id="regAgency" type="text" required placeholder="e.g. Royal Jaipur Estates" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Business Email *</label>
              <input id="regEmail" type="email" required placeholder="you@agency.in" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">WhatsApp / Phone *</label>
              <input id="regPhone" type="text" required placeholder="+91 98XXX XXXXX" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Password (min 6 chars) *</label>
            <input id="regPassword" type="password" required minlength="6" placeholder="Create strong password" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
          </div>
          <button type="submit" class="w-full py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold">Create Account &amp; Enter Studio</button>
        </form>
      </div>

      <!-- Authenticated Studio Workspace -->
      <div id="partnerWorkspace" class="hidden">
        <div class="bg-slate-900 rounded-3xl p-6 sm:p-8 text-white mb-6 relative overflow-hidden">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
              <span id="partnerBadgeRole" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-amber-300 text-xs font-medium mb-2">Partner</span>
              <h1 id="partnerAgencyHeading" class="font-display text-2xl sm:text-3xl font-semibold">Partner Studio</h1>
              <p id="partnerMetaLine" class="text-slate-300 text-xs sm:text-sm mt-1"></p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <button id="openOwnPortfolioBtn" type="button" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">
                <i data-lucide="external-link" class="w-4 h-4"></i> Shareable Catalog
              </button>
              <button id="logoutPartnerBtn" type="button" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-semibold">
                <i data-lucide="log-out" class="w-4 h-4"></i> Sign Out
              </button>
            </div>
          </div>

          <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mt-6">
            <div class="bg-white/10 border border-white/10 rounded-2xl p-4">
              <p class="text-xs text-slate-300">Active Listings</p>
              <p id="kpiListings" class="text-2xl font-bold mt-1">0</p>
            </div>
            <div class="bg-white/10 border border-white/10 rounded-2xl p-4">
              <p class="text-xs text-slate-300">Total Views</p>
              <p id="kpiViews" class="text-2xl font-bold mt-1">0</p>
            </div>
            <div class="bg-white/10 border border-white/10 rounded-2xl p-4">
              <p class="text-xs text-slate-300">Incoming Leads</p>
              <p id="kpiLeads" class="text-2xl font-bold mt-1">0</p>
            </div>
            <div class="bg-white/10 border border-white/10 rounded-2xl p-4">
              <p class="text-xs text-slate-300">Portfolio Value</p>
              <p id="kpiValue" class="text-2xl font-bold mt-1">₹0 Cr</p>
            </div>
          </div>
        </div>

        <!-- Studio Tabs -->
        <div class="flex items-center gap-1.5 bg-white p-1.5 rounded-2xl border border-slate-200 shadow-sm mb-6 w-fit">
          <button type="button" data-studio-tab="inventory" class="studio-tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold">My Inventory</button>
          <button type="button" data-studio-tab="publish" class="studio-tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold"><span id="publishTabLabel">Publish Listing</span></button>
          <button type="button" data-studio-tab="leads" class="studio-tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold">Leads &amp; Visits (<span id="studioLeadsBadge">0</span>)</button>
        </div>

        <div id="studio-inventory" class="space-y-3"></div>

        <div id="studio-publish" class="hidden">
          <form id="listingForm" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 sm:p-7 space-y-5 max-w-4xl">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
              <h2 id="formHeading" class="font-display text-2xl font-semibold text-slate-900">Publish New Property</h2>
              <button id="cancelEditBtn" type="button" class="hidden text-xs font-medium text-slate-500 px-3 py-1.5 rounded-lg border border-slate-200">Cancel Edit</button>
            </div>
            <input type="hidden" id="editPropertyId" value="" />

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-slate-700 mb-1">Property Title *</label>
                <input id="fTitle" type="text" required placeholder="e.g. The Aravalli Courtyard Villa" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Listing Intent *</label>
                <select id="fIntent" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                  <option value="Sale">For Sale</option>
                  <option value="New Launch">New Project Launch</option>
                  <option value="Rent">For Rent</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Property Type *</label>
                <select id="fType" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                  <option value="Villa">Signature Villa</option>
                  <option value="Apartment">Luxury Apartment</option>
                  <option value="Penthouse">Sky Penthouse</option>
                  <option value="Commercial">Grade-A Commercial</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">City *</label>
                <input id="fCity" type="text" required value="Jaipur" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Locality *</label>
                <input id="fLocality" type="text" required placeholder="e.g. Civil Lines" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
              </div>
              <div>
                <label id="fPriceLabel" class="block text-xs font-medium text-slate-700 mb-1">Price (₹ Lakhs) *</label>
                <input id="fPrice" type="number" step="any" min="1" required placeholder="245" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Super Area (sq.ft.) *</label>
                <input id="fArea" type="number" min="100" required placeholder="3200" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Bedrooms (BHK)</label>
                <input id="fBhk" type="number" min="0" max="12" value="3" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Bathrooms</label>
                <input id="fBaths" type="number" min="1" max="12" value="3" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Possession</label>
                <select id="fPossession" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                  <option value="Ready to Move">Ready to Move</option>
                  <option value="Dec 2027">Dec 2027</option>
                  <option value="Jun 2028">Jun 2028</option>
                  <option value="Immediate">Immediate</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">RERA Project / Agent ID *</label>
                <input id="fReraId" type="text" required placeholder="RAJ/P/2026/..." class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm" />
              </div>
            </div>

            <div>
              <label class="block text-xs font-medium text-slate-700 mb-2">Facilities &amp; Amenities</label>
              <div id="formAmenitiesGrid" class="flex flex-wrap gap-2"></div>
            </div>

            <div>
              <label class="block text-xs font-medium text-slate-700 mb-2">Upload Real Property Photo (JPG/PNG/WebP, max 5MB) or Choose Gallery Image</label>
              <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 mb-3" id="photoPresetGrid"></div>
              <input id="fPhotoFile" type="file" accept="image/jpeg,image/png,image/webp" class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-slate-900 file:text-white hover:file:bg-slate-800" />
            </div>

            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Architectural Description *</label>
              <textarea id="fDescription" rows="3" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm"></textarea>
            </div>

            <div class="flex justify-end gap-3 pt-2 border-t border-slate-100">
              <button type="submit" id="submitListingBtn" class="px-6 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold">Publish to Database</button>
            </div>
          </form>
        </div>

        <div id="studio-leads" class="hidden space-y-3"></div>
      </div>
    </section>

  </main>

  <footer class="bg-white border-t border-slate-200 mt-12">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500">
      <span class="font-display font-bold text-slate-900">AVASA ESTATES</span>
      <span>Powered by PHP 8 + PDO (MySQL/SQLite) + AJAX REST API</span>
    </div>
  </footer>

  <!-- PROPERTY DETAIL MODAL -->
  <div id="propertyModal" class="hidden fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
    <div id="modalBackdrop" class="fixed inset-0 bg-slate-950/65 backdrop-blur-sm"></div>
    <div class="relative min-h-screen flex items-center justify-center p-3 sm:p-6">
      <div class="relative bg-white rounded-3xl shadow-2xl border border-slate-200 w-full max-w-5xl overflow-hidden my-4">
        <button id="closeModalBtn" type="button" class="absolute top-4 right-4 z-20 w-10 h-10 rounded-full bg-white/90 text-slate-900 shadow-md flex items-center justify-center">
          <i data-lucide="x" class="w-5 h-5"></i>
        </button>
        <div id="modalBody"></div>
      </div>
    </div>
  </div>

  <div id="toastContainer" class="fixed bottom-5 right-5 z-50 flex flex-col gap-2 pointer-events-none"></div>

  <script src="assets/js/app.js"></script>
</body>
</html>
