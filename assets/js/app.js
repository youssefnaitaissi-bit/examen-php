// ============================================================
//  EventHub Pro — app.js
//  Remplace toutes les données mock par de vrais appels API
// ============================================================

let currentTab = 'all';
let selected   = null;
let debTimer   = null;
let dashTimer  = null;
let retryTimer = null;

// ── NAVIGATION ──────────────────────────────────────────────
function showSection(id, btn) {
  ['events', 'dashboard', 'create'].forEach(s =>
    document.getElementById('sec-' + s).classList.toggle('hidden', s !== id));
  document.querySelectorAll('.nav-link').forEach(b => b.classList.remove('active'));
  if (btn) btn.classList.add('active');
  if (id === 'events')    { loadEvents(); }
  if (id === 'dashboard') { startDash(); }
}

// ── LOAD EVENTS — vrai fetch vers api/events.php ────────────
async function loadEvents() {
  const kw  = document.getElementById('search-input').value.toLowerCase();
  const cat = document.getElementById('filter-cat').value;
  const pl  = document.getElementById('filter-places').value;

  showSkeletons();

  try {
    const res = await fetch('api/events.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ kw, cat, pl, tab: currentTab }),
    });

    if (!res.ok) throw new Error('HTTP ' + res.status);
    const json = await res.json();

    if (!json.success) throw new Error(json.message || 'Erreur API');

    renderCards(json.events);
    updateHero(json.events);

  } catch (err) {
    document.getElementById('events-grid').innerHTML = `
      <div class="col-span-3 text-center py-16">
        <div class="text-5xl mb-4">⚠️</div>
        <p class="font-display font-bold text-slate-600">Impossible de charger les événements</p>
        <p class="text-slate-400 text-sm mt-2">${err.message}</p>
        <button onclick="loadEvents()" class="mt-4 px-4 py-2 rounded-xl text-sm font-display font-bold text-white" style="background:#2563eb">
          Réessayer
        </button>
      </div>`;
  }
}

function filterTab(tab, el) {
  currentTab = tab;
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  el.classList.add('active');
  loadEvents();
}

// ── RENDER CARDS ────────────────────────────────────────────
const CAT_STYLE = {
  tech:     { bg: '#dbeafe', tx: '#1d4ed8' },
  design:   { bg: '#ede9fe', tx: '#6d28d9' },
  business: { bg: '#fef3c7', tx: '#b45309' },
  science:  { bg: '#dcfce7', tx: '#15803d' },
};

function renderCards(list) {
  const grid = document.getElementById('events-grid');
  if (!list || !list.length) {
    grid.innerHTML = `<div class="col-span-3 text-center py-16">
      <div class="text-5xl mb-4">🔍</div>
      <p class="font-display font-bold text-slate-600">Aucun événement trouvé</p>
      <p class="text-slate-400 text-sm mt-2">Modifiez vos filtres</p></div>`;
    return;
  }
  grid.innerHTML = list.map(e => {
    const pct  = Math.round(e.reg / e.cap * 100);
    const full = e.reg >= e.cap;
    const warn = pct >= 80 && !full;
    const bar  = full ? '#dc2626' : warn ? '#f59e0b' : e.color;
    const cs   = CAT_STYLE[e.cat] || { bg: '#f1f5f9', tx: '#334155' };
    const d    = new Date(e.date).toLocaleDateString('fr-FR',
      { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    const remaining = e.cap - e.reg;
    return `
    <div class="event-card bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col shadow-sm" data-id="${e.id}">
      <div class="h-2" style="background:${e.color}"></div>
      <div class="p-5 flex flex-col flex-1">
        <div class="flex items-start gap-2 mb-3 flex-wrap">
          <span class="badge" style="background:${cs.bg};color:${cs.tx}">${e.cat}</span>
          ${full
            ? '<span class="badge" style="background:#fee2e2;color:#dc2626">Complet</span>'
            : warn
              ? '<span class="badge" style="background:#fef3c7;color:#b45309">🔥 Quasi plein</span>'
              : ''}
        </div>
        <h3 class="font-display font-bold text-base text-slate-900 mb-1 leading-snug">${e.title}</h3>
        <p class="text-xs text-slate-500 mb-1 flex items-center gap-1">
          <svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>${d}
        </p>
        <p class="text-xs text-slate-500 mb-3 flex items-center gap-1">
          <svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M17.657 16.657L13.414 20.9a2 2 0 01-2.828 0l-4.243-4.243a8 8 0 1111.314 0z"/></svg>${e.loc}
        </p>
        <p class="text-xs text-slate-600 leading-relaxed flex-1">${e.desc}</p>
        <div class="mt-4">
          <div class="flex justify-between text-xs font-display font-bold mb-1">
            <span class="text-slate-500">Capacité</span>
            <span style="color:${bar}" id="pl-${e.id}">${e.reg} / ${e.cap}</span>
          </div>
          <div class="cap-bar">
            <div class="cap-bar-fill" id="bar-${e.id}" style="width:${pct}%;background:${bar}"></div>
          </div>
          ${!full ? `<p class="text-xs text-slate-400 mt-1">${remaining} place${remaining > 1 ? 's' : ''} restante${remaining > 1 ? 's' : ''}</p>` : ''}
        </div>
        <button
          ${full ? 'disabled' : `onclick="openReg(${e.id}, ${JSON.stringify(e).replace(/"/g, '&quot;')})"`}
          id="btn-${e.id}"
          class="mt-4 w-full py-2.5 rounded-xl font-display font-bold text-xs text-white tracking-wide transition
            ${full ? 'opacity-40 cursor-not-allowed' : 'hover:opacity-90'}"
          style="background:${full ? '#94a3b8' : e.color}">
          ${full ? 'Complet' : "S'inscrire →"}
        </button>
      </div>
    </div>`;
  }).join('');
}

// ── MODAL INSCRIPTION ────────────────────────────────────────
function openReg(id, eventObj) {
  selected = eventObj;
  if (!selected) return;
  const pct = Math.round(selected.reg / selected.cap * 100);
  const rem = selected.cap - selected.reg;
  document.getElementById('m-title').textContent = selected.title;
  document.getElementById('m-info').textContent  =
    new Date(selected.date).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })
    + ' · ' + selected.loc;
  document.getElementById('m-places').textContent = `${rem} place${rem > 1 ? 's' : ''} restante${rem > 1 ? 's' : ''}`;
  document.getElementById('m-bar').style.width      = pct + '%';
  document.getElementById('m-bar').style.background = pct >= 80 ? '#f59e0b' : '#2563eb';
  document.getElementById('r-name').value  = '';
  document.getElementById('r-email').value = '';
  document.getElementById('modal-reg').classList.remove('hidden');
}

function closeReg() {
  document.getElementById('modal-reg').classList.add('hidden');
  selected = null;
}

// ── SUBMIT INSCRIPTION — POST réel vers events/register.php ──
async function submitReg() {
  const name  = document.getElementById('r-name').value.trim();
  const email = document.getElementById('r-email').value.trim();
  if (!name || !email) { toast('Remplissez tous les champs', 'error'); return; }
  if (!selected) return;

  setLoad('btn-reg', 'lbl-reg', 'spn-reg', true, 'Inscription…');

  try {
    const res = await fetch('events/register.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ eventId: selected.id, name, email }),
    });

    const json = await res.json();

    if (!json.success) {
      toast(json.message || 'Erreur lors de l\'inscription', 'error');
      setLoad('btn-reg', 'lbl-reg', 'spn-reg', false, "S'inscrire & recevoir le ticket PDF");
      return;
    }

    // Mise à jour du compteur sur la carte SANS rechargement de page
    const newReg = json.registered;
    const cap    = json.capacity;
    const pct    = json.pct;
    const plEl   = document.getElementById(`pl-${selected.id}`);
    const barEl  = document.getElementById(`bar-${selected.id}`);
    const btnEl  = document.getElementById(`btn-${selected.id}`);

    if (plEl)  plEl.textContent    = `${newReg} / ${cap}`;
    if (barEl) barEl.style.width   = pct + '%';
    if (newReg >= cap && btnEl) {
      btnEl.disabled = true;
      btnEl.textContent = 'Complet';
      btnEl.style.background = '#94a3b8';
      btnEl.classList.add('opacity-40', 'cursor-not-allowed');
      toast(`🎉 ${selected.title} est maintenant complet !`, 'info');
    }
    if (pct >= 80 && pct < 100) {
      toast(`⚠️ Alerte : ${selected.title} est à ${pct}% — email envoyé à l'organisateur`, 'info');
    }

    closeReg();
    toast('Inscription réussie ! Votre ticket PDF sera envoyé par email.', 'success');

  } catch (err) {
    toast('Erreur réseau, veuillez réessayer.', 'error');
  }

  setLoad('btn-reg', 'lbl-reg', 'spn-reg', false, "S'inscrire & recevoir le ticket PDF");
}

// ── CREATE — POST réel vers events/create.php ───────────────
async function submitCreate() {
  const title = document.getElementById('f-title').value.trim();
  const desc  = document.getElementById('f-desc').value.trim();
  const date  = document.getElementById('f-date').value.trim();
  const lieu  = document.getElementById('f-lieu').value.trim();
  const cap   = document.getElementById('f-cap').value.trim();
  const cat   = document.getElementById('f-cat').value.trim();
  const email = document.getElementById('f-email').value.trim();

  if (!title || !date || !lieu || !cap || !cat || !email) {
    toast('Veuillez remplir tous les champs obligatoires.', 'error');
    return;
  }

  setLoad('btn-create', 'lbl-create', 'spn-create', true, 'Création…');

  try {
    const res = await fetch('events/create.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ title, description: desc, date, location: lieu, capacity: parseInt(cap), category: cat, org_email: email }),
    });

    const json = await res.json();

    if (!json.success) {
      toast(json.message || 'Erreur lors de la création', 'error');
    } else {
      toast('Événement créé avec succès !', 'success');
      ['f-title', 'f-desc', 'f-lieu', 'f-email'].forEach(id => document.getElementById(id).value = '');
      document.getElementById('f-cap').value  = '';
      document.getElementById('f-date').value = '';
      document.getElementById('f-cat').value  = '';
    }
  } catch (err) {
    toast('Erreur réseau, veuillez réessayer.', 'error');
  }

  setLoad('btn-create', 'lbl-create', 'spn-create', false, "Créer l'événement");
}

// ── DASHBOARD — fetch api/stats.php toutes les 30s ──────────
function startDash() {
  fetchStats();
  if (dashTimer) clearInterval(dashTimer);
  dashTimer = setInterval(fetchStats, 30000);
}

async function fetchStats() {
  if (retryTimer) { clearTimeout(retryTimer); retryTimer = null; }

  try {
    const res = await fetch('api/stats.php');
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const json = await res.json();
    if (!json.success) throw new Error(json.message);

    anim('d-total', json.total);
    anim('d-new',   json.new24);
    document.getElementById('d-taux').textContent  = json.taux + '%';
    document.getElementById('d-alert').textContent = json.alerts;

    // Top 3
    const CAT = CAT_STYLE;
    document.getElementById('top-list').innerHTML = (json.top3 || []).map((e, i) => {
      const bar = e.pct >= 100 ? '#dc2626' : e.pct >= 80 ? '#f59e0b' : '#2563eb';
      const badgeBg = e.pct >= 100 ? '#fee2e2' : e.pct >= 80 ? '#fef3c7' : '#dbeafe';
      const badgeTx = e.pct >= 100 ? '#dc2626' : e.pct >= 80 ? '#b45309' : '#1d4ed8';
      return `<div class="flex items-center gap-4 p-3 rounded-xl bg-slate-50">
        <span class="font-display font-black text-2xl text-slate-200">0${i + 1}</span>
        <div class="flex-1">
          <p class="font-display font-bold text-sm text-slate-900 mb-1">${e.title}</p>
          <div class="cap-bar"><div class="cap-bar-fill" style="width:${e.pct}%;background:${bar}"></div></div>
        </div>
        <span class="badge font-display" style="background:${badgeBg};color:${badgeTx}">${e.pct}%</span>
      </div>`;
    }).join('');

    // Toast si un événement vient de passer à 100%
    if (json.justFull && json.justFull.length) {
      json.justFull.forEach(title => toast(`🎉 "${title}" est maintenant complet !`, 'info'));
    }

    document.getElementById('last-update').textContent = 'Mis à jour à ' + json.updatedAt;

  } catch (err) {
    // Si erreur → réessayer après 10s SANS casser l'interface
    document.getElementById('last-update').textContent = 'Erreur — nouvel essai dans 10s';
    retryTimer = setTimeout(fetchStats, 10000);
  }
}

// ── HERO STATS ───────────────────────────────────────────────
function updateHero(events) {
  if (!events) return;
  const total     = events.length;
  const inscrits  = events.reduce((s, e) => s + e.reg, 0);
  const complets  = events.filter(e => e.reg >= e.cap).length;
  const now       = Date.now();
  const oneDayAgo = now - 86400000;
  // Pour "nouvelles 24h" on ne peut pas savoir sans API dédiée — on affiche complets comme proxy
  anim('h-total',    total);
  anim('h-inscrits', inscrits);
  anim('h-complets', complets);
  // h-new24 : chiffre issu de stats si disponible
}

// ── DEBOUNCE SEARCH ──────────────────────────────────────────
function debounceSearch() {
  clearTimeout(debTimer);
  debTimer = setTimeout(loadEvents, 400);
}

// ── LOGIN — POST vers auth/login.php ────────────────────────
async function doLogin() {
  const email = document.querySelector('#modal-login input[type=email]').value.trim();
  const pass  = document.querySelector('#modal-login input[type=password]').value.trim();
  if (!email || !pass) { toast('Remplissez email et mot de passe', 'error'); return; }

  try {
    const res  = await fetch('auth/login.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password: pass }),
    });
    const json = await res.json();
    if (!json.success) { toast(json.message || 'Identifiants incorrects', 'error'); return; }
    document.getElementById('modal-login').classList.add('hidden');
    toast('Connecté en tant qu\'organisateur — ' + json.user.name, 'success');
  } catch {
    toast('Erreur réseau', 'error');
  }
}

// Remplacer fakeLogin par doLogin
function fakeLogin() { doLogin(); }

function openLogin() { document.getElementById('modal-login').classList.remove('hidden'); }

// ── UTILS ────────────────────────────────────────────────────
function showSkeletons() {
  document.getElementById('events-grid').innerHTML = Array(3).fill(`
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <div class="skeleton h-2 w-full mb-4 -mx-5 -mt-5" style="width:calc(100%+40px);border-radius:0"></div>
      <div class="skeleton h-5 w-3/4 mb-2 mt-2"></div>
      <div class="skeleton h-3 w-1/2 mb-1"></div>
      <div class="skeleton h-3 w-2/3 mb-4"></div>
      <div class="skeleton h-2 w-full mb-4"></div>
      <div class="skeleton h-9 w-28 rounded-xl"></div>
    </div>`).join('');
}

function toast(msg, type = 'info') {
  const c = document.getElementById('toast-container');
  const t = document.createElement('div');
  t.className   = `toast ${type}`;
  t.textContent = msg;
  c.appendChild(t);
  setTimeout(() => {
    t.style.cssText = 'opacity:0;transform:translateX(120%);transition:all .3s';
    setTimeout(() => t.remove(), 300);
  }, 3500);
}

function setLoad(btn, lbl, spn, on, txt) {
  document.getElementById(btn).disabled = on;
  document.getElementById(spn).classList.toggle('hidden', !on);
  if (txt) document.getElementById(lbl).textContent = txt;
}

function anim(id, target) {
  const el = document.getElementById(id); if (!el) return;
  const start = parseInt(el.textContent) || 0, diff = target - start, steps = 20; let i = 0;
  const iv = setInterval(() => {
    i++;
    el.textContent = Math.round(start + diff * (i / steps));
    if (i >= steps) { el.textContent = target; clearInterval(iv); }
  }, 20);
}

function sleep(ms) { return new Promise(r => setTimeout(r, ms)); }

// ── INIT ─────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  loadEvents();

  document.getElementById('modal-reg').addEventListener('click',
    e => { if (e.target === e.currentTarget) closeReg(); });
  document.getElementById('modal-login').addEventListener('click',
    e => { if (e.target === e.currentTarget) e.currentTarget.classList.add('hidden'); });
});
