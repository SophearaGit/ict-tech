@extends('layouts.app')

@section('title', 'Admin Dashboard — ' . config('shop.store.name'))

@section('body-class', 'flex bg-gray-50 dark:bg-neutral-800')

@section('extra-styles')
{{-- The dark palette (screen only, admin only). Dark-mode colours live in this file, not below. --}}
<link rel="stylesheet" href="{{ asset('assets/css/admin-dark.css') }}" media="screen">
<style>
  /* Sidebar */
  .sidebar{transition:transform 0.3s ease;}

  /* Table row hover */
  .trow{transition:background 0.15s;}
  .trow:hover{background:#f5f6ff;}

  /* Status badge */
  .badge-in   {background:#dcfce7;color:#16a34a;}
  .badge-low  {background:#fef9c3;color:#ca8a04;}
  .badge-out  {background:#fee2e2;color:#dc2626;}
  .badge-paid {background:#e0e7ff;color:#4f46e5;}

  /* Modal */
  .modal-backdrop{background:rgba(0,0,0,0.25);backdrop-filter:blur(4px);}
  @keyframes modalIn{from{opacity:0;transform:scale(0.96)translateY(8px)}to{opacity:1;transform:scale(1)translateY(0)}}
  .modal-card{animation:modalIn 0.2s ease both;max-height:90vh;overflow-y:auto;}

  /* Input focus */
  .form-inp:focus{outline:none;border-color:#6366f1;box-shadow:0 0 0 3px rgba(99,102,241,0.12);}

  /* Toast */
  .toast-enter{animation:toastIn 0.3s ease both;}
  @keyframes toastIn{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}

  @keyframes spin{to{transform:rotate(360deg)}}
  .spin{animation:spin 1s linear infinite;}

  .tab-btn.active-tab{border-bottom:2px solid #6366f1;color:#4f46e5;font-weight:600;margin-bottom:-1px;}

  /* Brand ON/OFF switch (Brands page). Off is a mid grey, On is indigo; both are 3:1 or better on the card. */
  .brand-switch-track{position:relative;display:inline-block;width:2.25rem;height:1.25rem;border-radius:9999px;background:#6b7280;transition:background 0.15s;}
  .brand-switch-knob{position:absolute;top:0.125rem;left:0.125rem;width:1rem;height:1rem;border-radius:9999px;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,0.3);transition:transform 0.15s;}
  .brand-switch.is-on .brand-switch-track{background:#4f46e5;}
  .brand-switch.is-on .brand-switch-knob{transform:translateX(1rem);}

  /* Sidebar nav active state */
  .nav-item.active{background:#1f2937;color:#fff;box-shadow:inset 3px 0 0 #6366f1;}
  /* Tighter rows, so five group headings and the taller bottom block still leave every item in view on a laptop. */
  #sidebar .nav-item{padding-top:0.5rem;padding-bottom:0.5rem;}
  @media (max-height: 830px) {
    /* A short window (a 768 px laptop): shrink rows, gaps and the bottom block so the menu needs no scrolling. */
    #sidebar nav{padding-top:0.5rem;padding-bottom:0.5rem;}
    #sidebar nav > * + *{margin-top:0 !important;}
    #sidebar .nav-item{padding-top:0.375rem;padding-bottom:0.375rem;}
    #sidebar [data-nav-group]{padding-top:0.5rem;padding-bottom:0.125rem;}
    #sidebar .sidebar-foot{padding-top:0.5rem;padding-bottom:0.5rem;}
    #sidebar .sidebar-foot button{min-height:32px;}
  }

  /* Tables that turn into stacked cards on phones: class "rtable" on the <table>, data-label="Caption" on each <td>
     (an empty data-label means the cell is the card's title and shows no caption). */
  @media (max-width: 639px) {
    .rtable, .rtable tbody { display: block; }
    .rtable thead { display: none; }
    .rtable tr { display: block; padding: 0.75rem 1rem; border-bottom: 1px solid #f3f4f6; }
    .rtable td { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.4rem 0 !important; }
    .rtable td::before { content: attr(data-label); flex-shrink: 0; font-size: 0.65rem; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; color: #6b7280; }
    .rtable td[data-label=""]::before { display: none; }
    .rtable td:empty { display: none; }
    html.dark .rtable tr { border-bottom-color: #525252; }
    html.dark .rtable td::before { color: #d4d4d4; }
  }

  /* Printing (Sales Report): only the report, on plain white, whatever the theme */
  @media print {
    .no-print{display:none !important;}
    #admin-main{margin-left:0 !important;}
    /* A plain block page: the screen layout is a flex body with hidden overflow, which some
       browsers cut off after the first printed page. */
    html, body{display:block !important;background:#fff !important;overflow:visible !important;max-width:none !important;height:auto !important;}
    /* Dark mode paints the page dark grey; the printed text is forced dark, so keep the page white. */
    #admin-main, #admin-main main{background:#fff !important;}
    .glass-panel{box-shadow:none !important;background:#fff !important;border:1px solid #e5e7eb !important;backdrop-filter:none !important;-webkit-backdrop-filter:none !important;}
    /* Long tables must flow across pages, never clip inside a scroll box. */
    #view-report .overflow-hidden, #view-report .overflow-x-auto{overflow:visible !important;}
    #view-report tr{break-inside:avoid;}
    #view-report thead{display:table-header-group;}
    #view-report :not([class*="badge-"]){color:#111 !important;}
    #view-report thead tr{background:#f1f5f9 !important;}
  }
</style>
@endsection

@section('content')
<!-- ══════════════════════════════════════════════
    SIDEBAR
══════════════════════════════════════════════ -->
<aside id="sidebar" class="no-print sidebar glass-nav fixed dark:bg-neutral-800 dark:border-none top-0 left-0 h-full w-64 max-w-[85vw] bg-white border-r border-gray-100 shadow-sm z-40 flex flex-col -translate-x-full lg:translate-x-0">
  <!-- Logo -->
  <div class="px-6 py-5 border-b border-gray-100 flex items-center justify-between dark:border-none">
    <a href="{{ route('home') }}" class="flex items-center gap-2">
      <img src="{{ asset('assets/img/ICT.jpg') }}" alt="ICT Professional Training Center logo" class="w-9 h-9 rounded-full object-cover shrink-0"/>
      <span class="font-display font-bold text-gray-900 dark:text-white">ICT<span class="text-indigo-500">Tech</span></span>
    </a>
    <span class="text-[10px] bg-indigo-100 text-indigo-600 font-semibold px-2 py-0.5 rounded-full uppercase tracking-wide">Admin</span>
  </div>

  <!-- Nav -->
  <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1 dark:border-none">
    <p data-nav-group class="px-3 pt-1 pb-1 text-[10px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-300">Overview</p>
    <button onclick="showView('dashboard')" id="nav-dashboard" class="nav-item w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-700 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:text-white focus:bg-gray-800 active:bg-gray-800 dark:text-white dark:focus:bg-neutral-600 dark:active:bg-neutral-900 dark:hover:bg-neutral-600">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
      Dashboard
    </button>
    <a href="{{ route('shop') }}" target="_blank" class="nav-item w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-700 dark:text-white dark:focus:bg-neutral-600 dark:active:bg-neutral-900 dark:hover:bg-neutral-600 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 active:bg-gray-800 focus:text-white focus:bg-gray-800">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
      View shop
    </a>
    <p data-nav-group class="px-3 pt-3 pb-1 text-[10px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-300">Catalog</p>
    <button onclick="showView('products')" id="nav-products" class="nav-item w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-700 dark:text-white dark:focus:bg-neutral-600 dark:active:bg-neutral-900 dark:hover:bg-neutral-600 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 active:bg-gray-800 focus:text-white focus:bg-gray-800">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10"/></svg>
      Products
      <span id="low-stock-badge" class="ml-auto bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200 text-[10px] font-bold px-2 py-0.5 rounded-full hidden"></span>
    </button>
    <button onclick="showView('add')" id="nav-add" class="nav-item w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-700 dark:text-white dark:focus:bg-neutral-600 dark:active:bg-neutral-900 dark:hover:bg-neutral-600 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 active:bg-gray-800 focus:text-white focus:bg-gray-800">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
      Add product
    </button>
    <button onclick="showView('brands')" id="nav-brands" class="nav-item w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-700 dark:text-white dark:focus:bg-neutral-600 dark:active:bg-neutral-900 dark:hover:bg-neutral-600 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 active:bg-gray-800 focus:text-white focus:bg-gray-800">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
      Brands
    </button>
    <button onclick="showView('categories')" id="nav-categories" class="nav-item w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-700 dark:text-white dark:focus:bg-neutral-600 dark:active:bg-neutral-900 dark:hover:bg-neutral-600 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 active:bg-gray-800 focus:text-white focus:bg-gray-800">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
      Categories
    </button>
    <p data-nav-group class="px-3 pt-3 pb-1 text-[10px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-300">Sales</p>
    <button onclick="showView('history')" id="nav-history" class="nav-item w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-700 dark:text-white dark:focus:bg-neutral-600 dark:active:bg-neutral-900 dark:hover:bg-neutral-600 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 active:bg-gray-800 focus:text-white focus:bg-gray-800">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      Orders
    </button>
    <button onclick="showView('report')" id="nav-report" class="nav-item w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-700 dark:text-white dark:focus:bg-neutral-600 dark:active:bg-neutral-900 dark:hover:bg-neutral-600 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 active:bg-gray-800 focus:text-white focus:bg-gray-800">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-6m4 6V7m4 10v-3M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
      Sales report
    </button>
    <p data-nav-group class="px-3 pt-3 pb-1 text-[10px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-300">Inbox</p>
    <button onclick="showView('messages')" id="nav-messages" class="nav-item w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-700 dark:text-white dark:focus:bg-neutral-600 dark:active:bg-neutral-900 dark:hover:bg-neutral-600 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 active:bg-gray-800 focus:text-white focus:bg-gray-800">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
      Messages
    </button>
    {{-- Only owners are sent the Admins item and page. Staff also get 403 from the server if they type its address. --}}
    @if (Auth::guard('admin')->user()->isOwner())
    <p data-nav-group class="px-3 pt-3 pb-1 text-[10px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-300">Team</p>
    <button onclick="showView('admins')" id="nav-admins" class="nav-item w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-700 dark:text-white dark:focus:bg-neutral-600 dark:active:bg-neutral-900 dark:hover:bg-neutral-600 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 active:bg-gray-800 focus:text-white focus:bg-gray-800">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
      Admins
    </button>
    @endif
  </nav>

  <!-- User -->
  <div class="sidebar-foot px-4 py-3 border-t border-gray-100 dark:border-none">
    <div class="flex items-center gap-3 mb-2">
      <div class="w-8 h-8 bg-indigo-100 rounded-full flex items-center justify-center text-sm font-bold text-indigo-600">{{ substr(Auth::guard('admin')->user()->name, 0, 1) }}</div>
      <div class="min-w-0">
        <p class="text-xs font-semibold text-gray-800 dark:text-white truncate" id="admin-name">{{ Auth::guard('admin')->user()->name }}</p>
        <p class="text-[10px] text-gray-600 dark:text-gray-300" id="admin-role">{{ ucfirst(Auth::guard('admin')->user()->role) }}</p>
      </div>
    </div>
    <div class="flex flex-col gap-1">
      {{-- Every admin, owner or staff, can change their own password. --}}
      <button type="button" id="mypw-btn" onclick="openMyPassword()" class="w-full flex items-center gap-2.5 px-3 min-h-[36px] rounded-xl text-sm font-medium transition-colors text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-neutral-600">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
        My password
      </button>
      <form method="POST" action="{{ route('admin-logout') }}">
        @csrf
        <button type="submit" class="w-full flex items-center gap-2.5 px-3 min-h-[36px] rounded-xl text-sm font-medium transition-colors text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 text-gray-700 hover:bg-red-50 hover:text-red-600 dark:text-gray-200 dark:hover:bg-red-500/10 dark:hover:text-red-300">
          <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
          Log out
        </button>
      </form>
    </div>
  </div>
</aside>

<!-- Mobile sidebar overlay -->
<div id="mob-overlay" onclick="closeSidebar()" class="no-print hidden fixed inset-0 bg-black/30 z-30 lg:hidden"></div>

<!-- ══════════════════════════════════════════════
    MAIN CONTENT
══════════════════════════════════════════════ -->
<div id="admin-main" class="w-full lg:ml-64 flex flex-col dark:bg-neutral-800 dark:border-none">
  <!-- Top bar -->
  <div class="no-print glass-nav sticky top-0 z-20 bg-white/90 backdrop-blur-md border-b border-gray-100 px-3 sm:px-6 py-3 sm:py-3.5 flex items-center justify-between gap-2 dark:bg-neutral-800 dark:border-none">
    <!-- Left -->
    <div class="flex items-center gap-2 sm:gap-3 min-w-0">
      <button onclick="toggleSidebar()" class="glass-icon-btn border border-transparent p-2 rounded-xl transition-colors shrink-0">
        <svg id="sidebar-btn" class="w-5 h-5 text-neutral-800 dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
      </button>
      <h2 id="page-title" class="font-display font-bold text-base sm:text-lg text-gray-900 dark:text-white truncate">Dashboard</h2>
    </div>
    <!-- Right -->
    <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
      <div id="topbar-search" class="hidden items-center bg-gray-50 border border-gray-200 rounded-xl px-3 py-2 gap-2 dark:bg-slate-800/80 dark:border-slate-700 dark:focus-within:border-indigo-400/70 dark:focus-within:ring-2 dark:focus-within:ring-indigo-400/25">
        <svg class="w-3.5 h-3.5 text-gray-400 dark:text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        <input id="table-search" type="text" placeholder="Search products, brands, categories…" oninput="filterTable(this.value)"
          class="bg-transparent text-xs text-gray-700 placeholder-gray-400 dark:text-slate-200 dark:placeholder-slate-400 outline-none w-28 md:w-52 lg:w-64"/>
      </div>
      {{-- The one action of the page being shown (named, shown or hidden by updateHeaderAction() in admin.js). --}}
      <button id="header-action" type="button" onclick="runHeaderAction()" aria-label="Add product"
        class="flex items-center gap-1.5 bg-indigo-500 hover:bg-indigo-600 text-white text-xs font-semibold px-2.5 sm:px-4 min-h-[36px] rounded-xl transition-colors whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
        <span id="header-action-icon" class="flex"><svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg></span>
        <span id="header-action-label" class="hidden sm:inline">Add product</span>
      </button>
      <button onclick="toggleTheme()" aria-label="Toggle Dark Mode"
          class="glass-icon-btn border border-transparent p-2 rounded-xl transition-colors shrink-0">
          <svg class="w-5 h-5 text-neutral-800 dark:text-gray-300 hidden dark:block" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
          </svg>
          <svg class="w-5 h-5 text-gray-700 dark:text-gray-300 block dark:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
          </svg>
      </button>
    </div>
  </div>

  <!-- Views -->
  <main class="flex-1 p-3 sm:p-5 lg:p-6 space-y-5 sm:space-y-6 dark:bg-neutral-800 min-w-0">

    <!-- ──── DASHBOARD VIEW ──── -->
    <div id="view-dashboard">
      <!-- Sales Analytics: one month at a time, from the same numbers as the Sales Report page (see analytics.js) -->
      <div class="mb-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
          <h3 class="font-display font-bold text-sm text-gray-900 dark:text-white">Sales Analytics</h3>
          {{-- The options (this month and the 11 before it) are filled by analytics.js. --}}
          <select id="sales-month" onchange="setDashboardMonth(this.value)" aria-label="Sales month" class="form-inp bg-gray-50 border border-gray-200 rounded-xl px-3 py-1.5 text-sm transition-all cursor-pointer max-w-full">
            <option value="">This month</option>
          </select>
        </div>

        <!-- Orders, items sold, average order -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 mb-4">
          <div class="glass-panel bg-white dark:bg-neutral-700 rounded-2xl border border-gray-100 dark:border-none shadow-sm p-4 sm:p-5">
            <div class="flex items-center justify-between mb-3">
              <span class="text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wide">Orders</span>
              <div class="w-8 h-8 bg-indigo-50 dark:bg-neutral-600 rounded-lg flex items-center justify-center shrink-0">
                <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
              </div>
            </div>
            <p class="font-display font-bold text-2xl sm:text-3xl text-gray-900 dark:text-white" id="kpi-orders">0</p>
            <p id="kpi-orders-note" class="text-xs mt-1 text-gray-500 dark:text-gray-300">&nbsp;</p>
          </div>
          <div class="glass-panel bg-white dark:bg-neutral-700 rounded-2xl border border-gray-100 dark:border-none shadow-sm p-4 sm:p-5">
            <div class="flex items-center justify-between mb-3">
              <span class="text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wide">Items sold</span>
              <div class="w-8 h-8 bg-green-50 dark:bg-neutral-600 rounded-lg flex items-center justify-center shrink-0">
                <svg class="w-4 h-4 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
              </div>
            </div>
            <p class="font-display font-bold text-2xl sm:text-3xl text-gray-900 dark:text-white" id="kpi-items">0</p>
            <p id="kpi-items-note" class="text-xs mt-1 text-gray-500 dark:text-gray-300">&nbsp;</p>
          </div>
          <div class="glass-panel bg-white dark:bg-neutral-700 rounded-2xl border border-gray-100 dark:border-none shadow-sm p-4 sm:p-5">
            <div class="flex items-center justify-between mb-3">
              <span class="text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wide">Average order</span>
              <div class="w-8 h-8 bg-amber-50 dark:bg-neutral-600 rounded-lg flex items-center justify-center shrink-0">
                <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
              </div>
            </div>
            <p class="font-display font-bold text-2xl sm:text-3xl text-gray-900 dark:text-white" id="kpi-average">$0</p>
            <p id="kpi-average-note" class="text-xs mt-1 text-gray-500 dark:text-gray-300">&nbsp;</p>
          </div>
        </div>

        <!-- Best sellers: the 5 products with the most units sold in the chosen month -->
        <div class="glass-panel bg-white dark:bg-neutral-700 rounded-2xl border border-gray-100 dark:border-none shadow-sm overflow-hidden">
          <div class="flex flex-wrap items-baseline justify-between gap-x-3 px-4 sm:px-5 pt-4 pb-2">
            <h4 id="best-sellers-title" class="font-display font-bold text-sm text-gray-900 dark:text-white">Best sellers</h4>
            <p class="text-xs text-gray-500 dark:text-gray-300">Top 5 by quantity sold</p>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full">
              <thead><tr class="text-left bg-sky-100 dark:bg-neutral-600">
                <th class="pl-4 sm:pl-5 pr-2 py-3 text-xs font-semibold text-gray-700 dark:text-white w-10">#</th>
                <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Product</th>
                <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white hidden sm:table-cell">Brand</th>
                <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Sold</th>
                <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Revenue</th>
              </tr></thead>
              <tbody id="best-sellers-tbody"></tbody>
            </table>
          </div>
          <div id="best-sellers-empty" class="hidden text-center py-12">
            <div class="text-4xl mb-3">🧾</div>
            <p id="best-sellers-empty-title" class="text-gray-500 dark:text-white font-medium">No sales yet</p>
            <p class="text-gray-500 dark:text-gray-300 text-sm mt-1">Pick another month to see its best sellers.</p>
          </div>
          <p id="analytics-unavailable" class="hidden text-center py-12 text-sm text-gray-500 dark:text-gray-300">Analytics unavailable</p>
        </div>
      </div>

      <!-- Stat cards -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
        <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-5 dark:bg-neutral-700 dark:border-none">
          <div class="flex items-center justify-between mb-3">
            <span class="text-xs font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Total Products</span>
            <div class="w-8 h-8 bg-indigo-50 rounded-lg flex items-center justify-center shrink-0">
              <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10"/></svg>
            </div>
          </div>
          <p class="font-display font-bold text-2xl sm:text-3xl text-gray-900 dark:text-white" id="stat-total">0</p>
          <p class="text-xs text-gray-400 mt-1 dark:text-white">in catalog</p>
        </div>
        <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-5 dark:bg-neutral-700 dark:border-none">
          <div class="flex items-center justify-between mb-3">
            <span class="text-xs font-semibold text-gray-400 uppercase tracking-wide dark:text-white">In Stock</span>
            <div class="w-8 h-8 bg-green-50 rounded-lg flex items-center justify-center shrink-0">
              <svg class="w-4 h-4 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            </div>
          </div>
          <p class="font-display font-bold text-2xl sm:text-3xl text-gray-900 dark:text-white" id="stat-instock">0</p>
          <p class="text-xs text-gray-400 mt-1 dark:text-white">products available</p>
        </div>
        <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-5 dark:bg-neutral-700 dark:border-none">
          <div class="flex items-center justify-between mb-3">
            <span class="text-xs font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Low Stock</span>
            <div class="w-8 h-8 bg-amber-50 rounded-lg flex items-center justify-center shrink-0">
              <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19H19a2 2 0 001.75-2.98L13.75 4a2 2 0 00-3.5 0L3.25 16.02A2 2 0 005.07 19z"/></svg>
            </div>
          </div>
          <p class="font-display font-bold text-2xl sm:text-3xl text-gray-900 dark:text-white" id="stat-low">0</p>
          <p class="text-xs text-gray-400 mt-1 dark:text-white">need restocking</p>
        </div>
        <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-5 dark:bg-neutral-700 dark:border-none">
          <div class="flex items-center justify-between mb-3">
            <span class="text-xs font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Out of Stock</span>
            <div class="w-8 h-8 bg-red-50 rounded-lg flex items-center justify-center shrink-0">
              <svg class="w-4 h-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </div>
          </div>
          <p class="font-display font-bold text-2xl sm:text-3xl text-gray-900 dark:text-white" id="stat-out">0</p>
          <p class="text-xs text-gray-400 mt-1 dark:text-white">out of stock</p>
        </div>
      </div>

      <!-- Recent + Alerts row -->
      <div class="grid lg:grid-cols-3 gap-4">
        <!-- Recent products table -->
        <div class="lg:col-span-2 glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden dark:bg-neutral-700 dark:border-none">
          <div class="px-5 py-4 border-b border-gray-50 flex items-center justify-between">
            <h3 class="font-display font-bold text-sm text-gray-900 dark:text-white">Recent Products</h3>
            <button onclick="showView('products')" class="text-indigo-500 text-xs font-medium hover:underline">View all →</button>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full">
              <thead><tr class="text-left bg-gray-50/50 dark:bg-neutral-700">
                <th class="px-5 py-3 text-[10px] font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Product</th>
                <th class="px-3 py-3 text-[10px] font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Price</th>
                <th class="px-3 py-3 text-[10px] font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Stock</th>
                <th class="px-3 py-3 text-[10px] font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Status</th>
              </tr></thead>
              <tbody id="recent-tbody"></tbody>
            </table>
          </div>
        </div>

        <!-- Alerts panel -->
        <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden dark:bg-neutral-700 dark:border-none">
          <div class="px-5 py-4 border-b border-gray-50">
            <h3 class="font-display font-bold text-sm text-gray-900 dark:text-white">Stock Alerts</h3>
          </div>
          <div id="alerts-panel" class="p-4 space-y-2 max-h-80 overflow-y-auto"></div>
        </div>
      </div>
    </div>

    <!-- ──── PRODUCTS VIEW ──── -->
    <div id="view-products" class="hidden">
      <!-- Tabs -->
      <div class="flex flex-wrap items-end justify-between gap-x-3 border-b border-gray-200 mb-4">
       <div class="flex gap-0">
        <button onclick="filterByStatus('all')" data-tab="all" class="tab-btn active-tab px-4 py-2.5 text-sm text-indigo-600">All</button>
        <button onclick="filterByStatus('in')" data-tab="in" class="tab-btn px-4 py-2.5 text-sm text-gray-500 hover:text-gray-700">In Stock</button>
        <button onclick="filterByStatus('low')" data-tab="low" class="tab-btn px-4 py-2.5 text-sm text-gray-500 hover:text-gray-700">Low Stock</button>
        <button onclick="filterByStatus('out')" data-tab="out" class="tab-btn px-4 py-2.5 text-sm text-gray-500 hover:text-gray-700">Out of Stock</button>
       </div>
        <div class="flex flex-wrap items-center gap-2 mb-1.5">
          {{-- The options are filled by JavaScript from the brand list (see renderBrandFilters in admin.js). --}}
          <select id="products-brand-filter" onchange="setBrandFilter(this.value)" aria-label="Filter products by brand" class="form-inp bg-gray-50 border border-gray-200 rounded-xl px-3 py-1.5 text-sm transition-all cursor-pointer max-w-full sm:max-w-[14rem]"><option value="">All brands</option></select>
          {{-- Restocks every out-of-stock product of every brand, whatever brand is chosen on the left. --}}
          <button type="button" onclick="showBulkRestock()" title="Sets every out-of-stock product, of every brand, to 20" class="text-xs bg-indigo-50 text-indigo-600 font-semibold px-3 py-2 rounded-lg hover:bg-indigo-100 transition-colors">Bulk Restock All</button>
        </div>
      </div>

      <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden dark:bg-neutral-700 dark:border-none">
        <div class="overflow-x-auto">
          <table class="w-full rtable">
            <thead><tr class="text-left bg-gray-50/50 dark:bg-neutral-700 border-b border-gray-100 dark:border-neutral-600">
              <th class="px-5 py-3.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Product</th>
              <th class="px-3 py-3.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Price</th>
              <th class="px-3 py-3.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Stock</th>
              <th class="px-3 py-3.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Status</th>
              <th class="px-3 py-3.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wide dark:text-white">Actions</th>
            </tr></thead>
            <tbody id="products-tbody"></tbody>
          </table>
        </div>
        <div id="products-empty" class="hidden text-center py-16">
          <div class="text-4xl mb-3">📦</div>
          <p id="products-empty-title" class="text-gray-500 dark:text-white font-medium">No products found</p>
          <p id="products-empty-hint" class="text-gray-400 dark:text-gray-300 text-sm mt-1">Try adjusting your filter or search.</p>
        </div>
      </div>
    </div>

    <!-- ──── ADD PRODUCT VIEW ──── -->
    <div id="view-add" class="hidden w-full flex justify-center items-center">
      <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm p-5 sm:p-7 w-full max-w-2xl dark:bg-neutral-700 dark:border-none">
        <h3 class="font-display font-bold text-xl text-gray-900 dark:text-white mb-6" id="form-title">Add New Product</h3>
        <input type="hidden" id="edit-id"/>

        <div class="grid sm:grid-cols-2 gap-5">
          <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wide mb-1.5">Product Name *</label>
            <input id="f-name" type="text" placeholder="e.g. Iphone 17 pro max" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm transition-all"/>
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wide mb-1.5">Brand *</label>
            <select id="f-brand" onchange="onBrandChange(this)" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm transition-all cursor-pointer">
              <option value="">Select brand…</option>
              <option value="__new__">+ Add new brand…</option>
            </select>
            <div id="new-brand-box" class="hidden mt-2 flex gap-2">
              <input id="new-brand-name" type="text" maxlength="50" placeholder="New brand name" onkeydown="if (event.key === 'Enter') saveNewBrand()" class="form-inp flex-1 min-w-0 bg-gray-50 border border-gray-200 rounded-xl px-3 py-2 text-sm"/>
              <button type="button" onclick="saveNewBrand()" class="px-3 py-2 bg-indigo-500 hover:bg-indigo-600 text-white font-semibold rounded-xl text-xs transition-colors">Save</button>
              <button type="button" onclick="cancelNewBrand()" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold rounded-xl text-xs transition-colors">Cancel</button>
            </div>
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wide mb-1.5">Category *</label>
            {{-- The options are filled by categories.js from /admin/categories (only categories that are ON). --}}
            <select id="f-category" onchange="onCategoryChange(this)" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm transition-all cursor-pointer">
              <option value="">Select category…</option>
              <option value="__new__">+ Add new category…</option>
            </select>
            <div id="new-category-box" class="hidden mt-2 flex gap-2">
              <input id="new-category-name" type="text" maxlength="50" placeholder="New category name" onkeydown="if (event.key === 'Enter') saveNewCategory()" class="form-inp flex-1 min-w-0 bg-gray-50 border border-gray-200 rounded-xl px-3 py-2 text-sm"/>
              <button type="button" onclick="saveNewCategory()" class="px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl text-xs transition-colors">Save</button>
              <button type="button" onclick="cancelNewCategory()" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold rounded-xl text-xs transition-colors">Cancel</button>
            </div>
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wide mb-1.5">Price *</label>
            <div class="relative">
              <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-sm">$</span>
              <input id="f-price" type="number" min="0" step="0.01" placeholder="0.00" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl pl-7 pr-4 py-2.5 text-sm transition-all"/>
            </div>
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wide mb-1.5">Initial Quantity *</label>
            <input id="f-qty" type="number" min="0" placeholder="0" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm transition-all"/>
          </div>
          <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wide mb-1.5">Description</label>
            <textarea id="f-desc" rows="3" placeholder="Brief product description…" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm resize-none transition-all"></textarea>
          </div>
          <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wide mb-1.5">Photo (optional)</label>
            <div class="flex items-center gap-3">
              <div id="f-photo-preview" class="shrink-0"></div>
              <label for="f-photo-input" class="cursor-pointer px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold rounded-xl text-xs transition-colors">
                <span id="f-photo-label">Choose photo</span>
              </label>
              <input id="f-photo-input" type="file" accept="image/png,image/jpeg,image/webp" onchange="previewNewProductPhoto(this)" class="sr-only"/>
            </div>
            <p class="text-[11px] text-gray-400 dark:text-gray-300 mt-1">PNG, JPG or WebP, under 800 KB, at least 100 × 100 pixels. Without one, the shop shows a neutral placeholder.</p>
          </div>
          <div class="flex items-center gap-2">
            <input id="f-trending" type="checkbox" class="w-4 h-4 accent-indigo-500 cursor-pointer"/>
            <label for="f-trending" class="text-sm text-gray-700 dark:text-gray-300 cursor-pointer">Mark as Trending</label>
          </div>
        </div>

        <div id="form-error" class="hidden mt-4 bg-red-50 border border-red-100 text-red-600 text-xs rounded-xl px-4 py-2.5"></div>

        <div class="flex gap-3 mt-6">
          <button onclick="submitProductForm()" class="flex-1 bg-gray-900 hover:bg-indigo-600 text-white font-semibold py-3 rounded-xl text-sm transition-colors">
            <span id="form-btn-text">Add Product</span>
          </button>
          <button onclick="cancelEdit()" class="px-5 py-3 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold rounded-xl text-sm transition-colors">
            Cancel
          </button>
        </div>
      </div>
    </div>

    <!-- ──── MESSAGES VIEW ──── -->
    <div id="view-messages" class="hidden">
      <div class="glass-panel bg-white dark:bg-neutral-700 rounded-2xl border border-gray-100 dark:border-none shadow-sm overflow-hidden">
        <div id="messages-list" class="divide-y divide-gray-100 dark:divide-neutral-600"></div>
        <div id="messages-empty" class="hidden text-center py-16">
          <div class="text-4xl mb-3">📭</div>
          <p class="text-gray-500 dark:text-white font-medium">No messages yet</p>
          <p class="text-gray-400 dark:text-gray-300 text-sm mt-1">Submissions from the contact form will show up here.</p>
        </div>
      </div>
    </div>

    <!-- ──── BRANDS VIEW ──── -->
    <div id="view-brands" class="hidden">
      <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden dark:bg-neutral-700 dark:border-none">
        <div class="p-5 border-b border-gray-100 dark:border-neutral-600 flex flex-col sm:flex-row sm:items-center gap-3">
          <input id="brand-add-name" type="text" maxlength="50" placeholder="New brand name, e.g. Huawei" onkeydown="if (event.key === 'Enter') addBrand()" class="form-inp flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm transition-all"/>
          {{-- Optional logo: PNG, JPG or WebP under 800 KB. The real input is visually hidden but keyboard-reachable. --}}
          <label class="brand-logo-picker flex items-center gap-2.5 cursor-pointer rounded-xl border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-600 hover:bg-gray-100 focus-within:ring-2 focus-within:ring-indigo-500">
            <span id="brand-add-preview" class="w-8 h-8 shrink-0 rounded-full bg-gray-200 flex items-center justify-center text-gray-500" aria-hidden="true">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4-4a3 3 0 014 0l4 4m-2-2l1-1a3 3 0 014 0l2 2M4 20h16a1 1 0 001-1V5a1 1 0 00-1-1H4a1 1 0 00-1 1v14a1 1 0 001 1zm10-11h.01"/></svg>
            </span>
            <span id="brand-add-logo-label">Choose logo (optional)</span>
            <input id="brand-add-logo" type="file" accept="image/png,image/jpeg,image/webp" onchange="previewNewBrandLogo(this)" class="sr-only"/>
          </label>
          <button onclick="addBrand()" class="bg-gray-900 hover:bg-indigo-600 text-white font-semibold px-5 py-2.5 rounded-xl text-sm transition-colors">Add Brand</button>
        </div>
        {{-- One hidden picker shared by every row's "Change logo" button (pickBrandLogo sets the target brand). --}}
        <input id="brand-logo-input" type="file" accept="image/png,image/jpeg,image/webp" onchange="brandLogoPicked(this)" class="hidden"/>
        <div class="overflow-x-auto">
          <table class="w-full rtable">
            <thead><tr class="text-left bg-sky-100 dark:bg-neutral-600">
              <th class="px-5 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Logo</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Brand</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Products</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Status</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Actions</th>
            </tr></thead>
            <tbody id="brands-tbody"></tbody>
          </table>
        </div>
        <div id="brands-empty" class="hidden text-center py-16">
          <div class="text-4xl mb-3">🏷️</div>
          <p class="text-gray-500 dark:text-white font-medium">No brands yet</p>
          <p class="text-gray-400 dark:text-gray-300 text-sm mt-1">Add a brand above, then pick it when you add a product.</p>
        </div>
      </div>
    </div>

    <!-- ──── CATEGORIES VIEW ──── -->
    <div id="view-categories" class="hidden">
      <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden dark:bg-neutral-700 dark:border-none">
        <div class="p-5 border-b border-gray-100 dark:border-neutral-600 flex flex-col sm:flex-row sm:items-center gap-3">
          <input id="category-add-name" type="text" maxlength="50" placeholder="New category name, e.g. Gaming Mice" onkeydown="if (event.key === 'Enter') addCategory()" class="form-inp flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm transition-all"/>
          {{-- No icon field when adding: a new category gets the default 📦, and the icon can be changed with Edit. --}}
          <button onclick="addCategory()" class="bg-gray-900 hover:bg-indigo-600 text-white font-semibold px-5 py-2.5 rounded-xl text-sm transition-colors">Add Category</button>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead><tr class="text-left bg-sky-100 dark:bg-neutral-600">
              <th class="px-5 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Icon</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Category</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Code</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Products</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Status</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Actions</th>
            </tr></thead>
            <tbody id="categories-tbody"></tbody>
          </table>
        </div>
        <div id="categories-empty" class="hidden text-center py-16">
          <div class="text-4xl mb-3">🗂️</div>
          <p class="text-gray-500 dark:text-white font-medium">No categories yet</p>
          <p class="text-gray-400 dark:text-gray-300 text-sm mt-1">Add a category above, then pick it when you add a product.</p>
        </div>
      </div>
    </div>

    {{-- ──── ADMINS VIEW (owners only) ──── --}}
    @if (Auth::guard('admin')->user()->isOwner())
    <div id="view-admins" class="hidden">
      <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden dark:bg-neutral-700 dark:border-none">
        <div class="p-5 border-b border-gray-100 dark:border-neutral-600">
          <div class="flex flex-col lg:flex-row lg:items-center gap-3">
            <input id="admin-add-name" type="text" maxlength="60" placeholder="Name, e.g. Dara" aria-label="Name" onkeydown="if (event.key === 'Enter') addAdmin()" class="form-inp min-w-0 flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm transition-all"/>
            <input id="admin-add-email" type="email" maxlength="255" placeholder="Email, e.g. dara@example.com" aria-label="Email" autocomplete="off" onkeydown="if (event.key === 'Enter') addAdmin()" class="form-inp min-w-0 flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm transition-all"/>
            <div class="flex min-w-0 flex-1 gap-2">
              <input id="admin-add-password" type="password" maxlength="72" placeholder="Password (8 or more characters)" aria-label="Password" autocomplete="new-password" onkeydown="if (event.key === 'Enter') addAdmin()" class="form-inp min-w-0 flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm transition-all"/>
              <button type="button" id="admin-add-password-toggle" onclick="toggleAddAdminPassword()" aria-pressed="false" class="shrink-0 bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white font-semibold px-3 py-2.5 rounded-xl text-sm transition-colors">Show</button>
            </div>
            <button onclick="addAdmin()" class="bg-gray-900 hover:bg-indigo-600 text-white font-semibold px-5 py-2.5 rounded-xl text-sm transition-colors">Add Staff</button>
          </div>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full rtable">
            <thead><tr class="text-left bg-sky-100 dark:bg-neutral-600">
              <th class="px-5 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Name</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Email</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Role</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Last sign-in</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Status</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Actions</th>
            </tr></thead>
            <tbody id="admins-tbody"></tbody>
          </table>
        </div>
      </div>
    </div>
    @endif

    <!-- ──── ORDERS VIEW (element ids keep their old "history" names) ──── -->
    <div id="view-history" class="hidden">
      <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden dark:bg-neutral-700 dark:border-none">
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead><tr class="text-left bg-sky-100 dark:bg-neutral-600">
              <th class="px-5 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Order</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Customer</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white hidden sm:table-cell">Items</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Total</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white hidden md:table-cell">Payment</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Status</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white hidden md:table-cell">Date</th>
              <th class="px-3 py-3.5 text-xs font-semibold text-gray-700 dark:text-white">Actions</th>
            </tr></thead>
            <tbody id="history-tbody"></tbody>
          </table>
        </div>
        <div id="history-empty" class="hidden text-center py-16">
          <div class="text-4xl mb-3">🧾</div>
          <p id="history-empty-title" class="text-gray-500 dark:text-white font-medium">No orders yet</p>
          <p id="history-empty-hint" class="text-gray-400 dark:text-gray-300 text-sm mt-1">Orders placed in the store will show up here.</p>
        </div>
      </div>
    </div>

    <!-- ──── SALES REPORT VIEW ──── -->
    <div id="view-report" class="hidden space-y-5">
      <!-- Controls (not printed) -->
      <div class="no-print glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-5 dark:bg-neutral-700 dark:border-none flex flex-col lg:flex-row lg:items-center gap-3">
        <div class="inline-flex self-start rounded-xl bg-gray-100 dark:bg-neutral-600 p-1" role="group" aria-label="Report period">
          <button id="report-period-day" onclick="setReportPeriod('day')" class="px-4 py-1.5 rounded-lg text-sm font-semibold transition-colors">Day</button>
          <button id="report-period-week" onclick="setReportPeriod('week')" class="px-4 py-1.5 rounded-lg text-sm font-semibold transition-colors">Week</button>
          <button id="report-period-month" onclick="setReportPeriod('month')" class="px-4 py-1.5 rounded-lg text-sm font-semibold transition-colors">Month</button>
        </div>
        <input id="report-date" type="date" min="2000-01-01" max="2100-12-31" onchange="loadSalesReport()" aria-label="Report date" class="form-inp bg-gray-50 border border-gray-200 rounded-xl px-4 py-2 text-sm transition-all"/>
        <input id="report-month" type="month" min="2000-01" max="2100-12" onchange="loadSalesReport()" aria-label="Report month" class="hidden form-inp bg-gray-50 border border-gray-200 rounded-xl px-4 py-2 text-sm transition-all"/>
        {{-- Filled by sales-report.js from the report answer: every brand now and every brand ever sold. --}}
        <select id="report-brand" onchange="setReportBrand(this.value)" aria-label="Report brand" class="form-inp bg-gray-50 border border-gray-200 rounded-xl px-4 py-2 text-sm transition-all cursor-pointer max-w-full sm:max-w-[14rem]">
          <option value="">All brands</option>
        </select>
        <div class="flex gap-2 lg:ml-auto">
          <button onclick="downloadSalesReportCsv()" class="bg-gray-900 hover:bg-indigo-600 text-white font-semibold px-4 py-2 rounded-xl text-sm transition-colors">Download CSV</button>
          <button onclick="printSalesReport()" class="bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white font-semibold px-4 py-2 rounded-xl text-sm transition-colors">Print</button>
        </div>
      </div>

      <div id="report-error" class="hidden bg-red-50 border border-red-100 text-red-600 text-sm rounded-xl px-4 py-3"></div>

      <!-- Title (printed too) -->
      <h3 id="report-title" class="font-display font-bold text-lg text-gray-900 dark:text-white">Sales report</h3>

      <!-- Totals -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm p-4 dark:bg-neutral-700 dark:border-none">
          <p class="text-xs font-semibold text-gray-400 dark:text-gray-300 uppercase tracking-wide">Orders</p>
          <p id="report-orders" class="font-display font-bold text-2xl text-gray-900 dark:text-white mt-1">—</p>
        </div>
        <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm p-4 dark:bg-neutral-700 dark:border-none">
          <p class="text-xs font-semibold text-gray-400 dark:text-gray-300 uppercase tracking-wide">Items sold</p>
          <p id="report-items" class="font-display font-bold text-2xl text-gray-900 dark:text-white mt-1">—</p>
        </div>
        <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm p-4 dark:bg-neutral-700 dark:border-none">
          <p class="text-xs font-semibold text-gray-400 dark:text-gray-300 uppercase tracking-wide">Revenue</p>
          <p id="report-revenue" class="font-display font-bold text-2xl text-gray-900 dark:text-white mt-1">—</p>
        </div>
        <div class="glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm p-4 dark:bg-neutral-700 dark:border-none">
          <p class="text-xs font-semibold text-gray-400 dark:text-gray-300 uppercase tracking-wide">Average order</p>
          <p id="report-average" class="font-display font-bold text-2xl text-gray-900 dark:text-white mt-1">—</p>
        </div>
      </div>

      <div id="report-empty" class="hidden glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm text-center py-16 dark:bg-neutral-700 dark:border-none">
        <div class="text-4xl mb-3">🧾</div>
        <p id="report-empty-title" class="text-gray-500 dark:text-white font-medium">No sales in this period</p>
        <p class="text-gray-400 dark:text-gray-300 text-sm mt-1">Pick another day, week or month.</p>
      </div>

      <!-- By day (Week and Month) -->
      <div id="report-days-card" class="hidden glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden dark:bg-neutral-700 dark:border-none">
        <h4 class="px-5 pt-4 pb-2 font-display font-bold text-sm text-gray-900 dark:text-white">By day</h4>
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead><tr class="text-left bg-sky-100 dark:bg-neutral-600">
              <th class="px-5 py-3 text-xs font-semibold text-gray-700 dark:text-white">Date</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Orders</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Items</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Revenue</th>
            </tr></thead>
            <tbody id="report-days-tbody"></tbody>
          </table>
        </div>
      </div>

      <!-- Orders (Day only) -->
      <div id="report-orders-card" class="hidden glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden dark:bg-neutral-700 dark:border-none">
        <h4 class="px-5 pt-4 pb-2 font-display font-bold text-sm text-gray-900 dark:text-white">Orders</h4>
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead><tr class="text-left bg-sky-100 dark:bg-neutral-600">
              <th class="px-5 py-3 text-xs font-semibold text-gray-700 dark:text-white">Order</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Time</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Payment</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Status</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Items</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Total</th>
            </tr></thead>
            <tbody id="report-orders-tbody"></tbody>
          </table>
        </div>
      </div>

      <!-- What sold -->
      <div id="report-products-card" class="hidden glass-panel bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden dark:bg-neutral-700 dark:border-none">
        <h4 class="px-5 pt-4 pb-2 font-display font-bold text-sm text-gray-900 dark:text-white">What sold</h4>
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead><tr class="text-left bg-sky-100 dark:bg-neutral-600">
              <th class="px-5 py-3 text-xs font-semibold text-gray-700 dark:text-white">Product</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Brand</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Quantity</th>
              <th class="px-3 py-3 text-xs font-semibold text-gray-700 dark:text-white">Revenue</th>
            </tr></thead>
            <tbody id="report-products-tbody"></tbody>
          </table>
        </div>
      </div>
    </div>

  </main>

</div>

<!-- ══════════════════════════════════════════════
      EDIT MODAL (quick inline qty / details edit)
══════════════════════════════════════════════ -->
<div id="edit-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop">
  <div class="modal-card glass-panel bg-white dark:bg-neutral-700 rounded-2xl shadow-2xl w-full max-w-md p-7 border border-gray-100 dark:border-none">
    <div class="flex items-center justify-between mb-5">
      <h3 class="font-display font-bold text-lg text-gray-900 dark:text-white">Edit Product</h3>
      <button onclick="closeModal()" class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-neutral-600 transition-colors">
        <svg class="w-4 h-4 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
      </button>
    </div>

    <div class="space-y-4">
      <div>
        <label class="block text-xs font-semibold text-gray-500 dark:text-gray-300 uppercase tracking-wide mb-1">Product Name</label>
        <input id="m-name" type="text" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm"/>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-gray-500 dark:text-gray-300 uppercase tracking-wide mb-1">Brand</label>
          <select id="m-brand" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm cursor-pointer">
            <option value="">Select brand…</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-500 dark:text-gray-300 uppercase tracking-wide mb-1">Category</label>
          <select id="m-category" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm cursor-pointer">
            <option value="">Select category…</option>
          </select>
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-gray-500 dark:text-gray-300 uppercase tracking-wide mb-1">Price ($)</label>
          <input id="m-price" type="number" min="0" step="0.01" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm"/>
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-500 dark:text-gray-300 uppercase tracking-wide mb-1">Quantity</label>
          <input id="m-qty" type="number" min="0" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm"/>
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-gray-500 dark:text-gray-300 uppercase tracking-wide mb-1">Description</label>
        <textarea id="m-desc" rows="2" class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm resize-none"></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-gray-500 dark:text-gray-300 uppercase tracking-wide mb-1">Photo</label>
        <div class="flex items-center gap-3">
          <div id="m-photo-preview" class="shrink-0"></div>
          <div class="flex flex-wrap gap-2">
            <button type="button" id="m-photo-choose" onclick="document.getElementById('m-photo-input').click()" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white font-semibold rounded-lg text-xs transition-colors">Choose photo</button>
            <button type="button" id="m-photo-remove" onclick="removeProductPhoto()" class="hidden px-3 py-1.5 bg-gray-100 hover:bg-red-50 hover:text-red-600 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white font-semibold rounded-lg text-xs transition-colors">Remove photo</button>
          </div>
          <input id="m-photo-input" type="file" accept="image/png,image/jpeg,image/webp" onchange="productPhotoPicked(this)" class="hidden"/>
        </div>
        <p class="text-[11px] text-gray-400 dark:text-gray-300 mt-1">PNG, JPG or WebP, under 800 KB, at least 100 × 100 pixels. It is saved as soon as you choose it.</p>
      </div>
      <div class="flex items-center gap-2">
        <input id="m-trending" type="checkbox" class="w-4 h-4 accent-indigo-500 cursor-pointer"/>
        <label for="m-trending" class="text-sm text-gray-700 dark:text-gray-300 cursor-pointer">Trending</label>
      </div>
    </div>

    <div class="flex gap-3 mt-6">
      <button onclick="saveModal()" class="flex-1 bg-indigo-500 hover:bg-indigo-600 text-white font-semibold py-2.5 rounded-xl text-sm transition-colors">Save Changes</button>
      <button onclick="closeModal()" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white font-semibold rounded-xl text-sm transition-colors">Cancel</button>
    </div>
  </div>
</div>

<!-- Quick-restock modal -->
<div id="restock-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop">
  <div class="modal-card glass-panel bg-white dark:bg-neutral-700 rounded-2xl shadow-2xl w-full max-w-sm p-6 border border-gray-100 dark:border-none">
    <div class="flex items-center justify-between mb-4">
      <h3 class="font-display font-bold text-gray-900 dark:text-white">Restock Product</h3>
      <button onclick="closeRestockModal()" class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-neutral-600 transition-colors">
        <svg class="w-4 h-4 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
      </button>
    </div>
    <p class="text-sm text-gray-600 dark:text-gray-300 mb-1">Product: <strong id="rs-name" class="text-gray-900 dark:text-white"></strong></p>
    <p class="text-xs text-gray-400 dark:text-gray-300 mb-4">Current stock: <span id="rs-current"></span> units</p>
    <div class="space-y-3">
      <div>
        <label class="block text-xs font-semibold text-gray-500 dark:text-gray-300 uppercase tracking-wide mb-1">Set New Quantity</label>
        <input id="rs-qty" type="number" min="0" placeholder="Enter quantity…"
          class="form-inp w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm"/>
      </div>
      <div class="grid grid-cols-3 gap-2">
        <button onclick="setRestockQty(10)" class="bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white text-xs font-semibold py-2 rounded-lg transition-colors">+10</button>
        <button onclick="setRestockQty(25)" class="bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white text-xs font-semibold py-2 rounded-lg transition-colors">+30</button>
        <button onclick="setRestockQty(50)" class="bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white text-xs font-semibold py-2 rounded-lg transition-colors">+50</button>
      </div>
    </div>
    <div class="flex gap-3 mt-5">
      <button onclick="confirmRestock()" class="flex-1 bg-green-600 hover:bg-green-700 text-white font-semibold py-2.5 rounded-xl text-sm transition-colors">Confirm Restock</button>
      <button onclick="closeRestockModal()" class="px-4 py-2.5 bg-gray-100 text-gray-700 dark:bg-neutral-600 dark:text-white font-semibold rounded-xl text-sm">Cancel</button>
    </div>
  </div>
</div>

<!-- My password modal (every admin) -->
<div id="mypw-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="mypw-title">
  <div class="modal-card glass-panel bg-white dark:bg-neutral-700 rounded-2xl shadow-2xl w-full max-w-sm p-6 border border-gray-100 dark:border-none">
    <div class="flex items-center justify-between mb-4">
      <h3 id="mypw-title" class="font-display font-bold text-gray-900 dark:text-white">My password</h3>
      <button type="button" onclick="closeMyPassword()" aria-label="Close" class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-neutral-600 transition-colors">
        <svg class="w-4 h-4 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
      </button>
    </div>
    <form onsubmit="saveMyPassword(); return false;" class="space-y-3" autocomplete="off">
      <div>
        <label for="mypw-current" class="block text-xs font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide mb-1">Current password</label>
        <div class="flex gap-2">
          <input id="mypw-current" type="password" maxlength="72" autocomplete="current-password" class="form-inp min-w-0 flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm"/>
          <button type="button" id="mypw-current-toggle" onclick="togglePasswordField('mypw-current', this)" aria-pressed="false" aria-controls="mypw-current" aria-label="Show current password" class="shrink-0 bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white font-semibold px-3 py-2.5 rounded-xl text-sm transition-colors">Show</button>
        </div>
      </div>
      <div>
        <label for="mypw-new" class="block text-xs font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide mb-1">New password</label>
        <div class="flex gap-2">
          <input id="mypw-new" type="password" maxlength="72" placeholder="8 or more characters" autocomplete="new-password" class="form-inp min-w-0 flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm"/>
          <button type="button" id="mypw-new-toggle" onclick="togglePasswordField('mypw-new', this)" aria-pressed="false" aria-controls="mypw-new" aria-label="Show new password" class="shrink-0 bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white font-semibold px-3 py-2.5 rounded-xl text-sm transition-colors">Show</button>
        </div>
      </div>
      <div>
        <label for="mypw-repeat" class="block text-xs font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide mb-1">Repeat new password</label>
        <div class="flex gap-2">
          <input id="mypw-repeat" type="password" maxlength="72" autocomplete="new-password" class="form-inp min-w-0 flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm"/>
          <button type="button" id="mypw-repeat-toggle" onclick="togglePasswordField('mypw-repeat', this)" aria-pressed="false" aria-controls="mypw-repeat" aria-label="Show repeat new password" class="shrink-0 bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white font-semibold px-3 py-2.5 rounded-xl text-sm transition-colors">Show</button>
        </div>
      </div>
      <p id="mypw-error" role="alert" class="hidden text-sm font-medium text-red-900 dark:text-red-300"></p>
      <div class="flex gap-3 pt-1">
        <button type="submit" class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-2.5 rounded-xl text-sm transition-colors">Save password</button>
        <button type="button" onclick="closeMyPassword()" class="px-4 py-2.5 bg-gray-100 text-gray-700 dark:bg-neutral-600 dark:text-white font-semibold rounded-xl text-sm">Cancel</button>
      </div>
    </form>
  </div>
</div>

{{-- The one confirmation dialog for every risky action (Bulk Restock, deletes); its content is filled by confirmAction() in admin.js. --}}
<div id="confirm-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="confirm-title" onclick="if (event.target === this) answerConfirm(false)">
  <div class="modal-card glass-panel bg-white dark:bg-neutral-700 rounded-2xl shadow-2xl w-full max-w-sm p-6 border border-gray-100 dark:border-none text-center">
    <div id="confirm-body"></div>
  </div>
</div>

<!-- Toast -->
<div id="admin-toast" class="no-print fixed bottom-6 right-6 z-[200] pointer-events-none"></div>
@endsection

@section('extra-scripts')
<script>
  // toggleSidebar() lives in assets/js/admin.js (loaded below); closeSidebar()
  // is only used by the mobile overlay's onclick, so it stays here.
  function closeSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('mob-overlay');
    sidebar.classList.add('-translate-x-full');
    overlay.classList.add('hidden');
  }
</script>
<script src="{{ asset('assets/js/admin.js') }}"></script>
<script src="{{ asset('assets/js/analytics.js') }}"></script>
<script src="{{ asset('assets/js/sales-report.js') }}"></script>
<script src="{{ asset('assets/js/categories.js') }}"></script>
<script src="{{ asset('assets/js/admins.js') }}"></script>
@endsection
