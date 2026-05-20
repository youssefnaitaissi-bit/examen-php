// ============================================================
//  EventHub Pro — app.js
//  Client-side interaction and rendering aligned with MVC framework.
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

// ── LOAD EVENTS ─────────────────────────────────────────────
async function loadEvents() {
  const kw  = document.getElementById('search-input').value.toLowerCase();
  const cat = document.getElementById('filter-cat').value;
  const pl  = document.getElementById('filter-places').value;

  showSkeletons();

  try {
    const res = await fetch('api/events', {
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
      <div style="grid-column: 1 / -1; text-align: center; padding: 60px 24px;">
        <div style="font-size: 3rem; margin-bottom: 16px;">⚠️</div>
        <p class="font-display" style="font-weight: 700; color: var(--text-muted);">Impossible de charger les événements</p>
        <p style="color: var(--text-muted); font-size: 0.85rem; margin-top: 8px;">${err.message}</p>
        <button onclick="loadEvents()" class="btn btn-primary" style="margin-top: 20px;">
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
  tech:     { bg: 'rgba(59, 130, 246, 0.1)', tx: '#60a5fa' },
  design:   { bg: 'rgba(139, 92, 246, 0.1)', tx: '#a78bfa' },
  business: { bg: 'rgba(245, 158, 11, 0.1)', tx: '#fbbf24' },
  science:  { bg: 'rgba(239, 68, 68, 0.1)', tx: '#f87171' },
};

function renderCards(list) {
  const grid = document.getElementById('events-grid');
  if (!list || !list.length) {
    grid.innerHTML = `
      <div style="grid-column: 1 / -1; text-align: center; padding: 60px 24px;">
        <div style="font-size: 3rem; margin-bottom: 16px;">🔍</div>
        <p class="font-display" style="font-weight: 700; color: var(--text-muted);">Aucun événement trouvé</p>
        <p style="color: var(--text-muted); font-size: 0.85rem; margin-top: 8px;">Modifiez vos filtres ou effectuez une nouvelle recherche</p>
      </div>`;
    return;
  }
  
  grid.innerHTML = list.map(e => {
    const pct  = Math.round(e.reg / e.cap * 100);
    const full = e.reg >= e.cap;
    const warn = pct >= 80 && !full;
    const bar  = full ? '#ef4444' : warn ? '#f59e0b' : e.color;
    const cs   = CAT_STYLE[e.cat] || { bg: 'rgba(255, 255, 255, 0.05)', tx: '#94a3b8' };
    const d    = new Date(e.date).toLocaleDateString('fr-FR', {
      weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit'
    });
    const remaining = e.cap - e.reg;
    
    return `
    <div class="event-card" data-id="${e.id}">
      <div class="event-card-header-bar" style="background:${e.color}"></div>
      <div class="event-card-body">
        <div class="event-tags">
          <span class="badge" style="background:${cs.bg}; color:${cs.tx}">${e.cat}</span>
          ${full
            ? '<span class="badge" style="background:rgba(239,68,68,0.1); color:#ef4444">Complet</span>'
            : warn
              ? '<span class="badge" style="background:rgba(245,158,11,0.1); color:#f59e0b">🔥 Quasi plein</span>'
              : ''}
        </div>
        <h3 class="event-title">${e.title}</h3>
        <div class="event-meta">
          <div class="meta-item">
            <svg class="meta-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            <span>${d}</span>
          </div>
          <div class="meta-item">
            <svg class="meta-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M17.657 16.657L13.414 20.9a2 2 0 01-2.828 0l-4.243-4.243a8 8 0 1111.314 0z"/></svg>
            <span>${e.loc}</span>
          </div>
        </div>
        <p class="event-desc">${e.desc}</p>
        
        <div class="capacity-container">
          <div class="capacity-info">
            <span style="color: var(--text-muted)">Capacité</span>
            <span style="color:${bar}" id="pl-${e.id}">${e.reg} / ${e.cap}</span>
          </div>
          <div class="cap-bar">
            <div class="cap-bar-fill" id="bar-${e.id}" style="width:${pct}%; background:${bar}"></div>
          </div>
          ${!full ? `<p class="capacity-remaining">${remaining} place${remaining > 1 ? 's' : ''} restante${remaining > 1 ? 's' : ''}</p>` : ''}
        </div>
        
        <button
          ${full ? 'disabled' : `onclick="openReg(${e.id}, ${JSON.stringify(e).replace(/"/g, '&quot;')})"`}
          id="btn-${e.id}"
          class="btn btn-accent btn-full btn-loader"
          style="margin-top: 20px; background:${full ? 'rgba(255,255,255,0.05)' : e.color}; color:${full ? 'var(--text-muted)' : 'var(--bg-deep)'}; border: ${full ? '1px solid var(--border-glass)' : 'none'}">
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
  document.getElementById('m-bar').style.background = pct >= 80 ? '#f59e0b' : '#3b82f6';
  document.getElementById('r-name').value  = '';
  document.getElementById('r-email').value = '';
  document.getElementById('modal-reg').classList.remove('hidden');
}

function closeReg() {
  document.getElementById('modal-reg').classList.add('hidden');
  selected = null;
}

// ── SUBMIT INSCRIPTION ───────────────────────────────────────
async function submitReg() {
  const name  = document.getElementById('r-name').value.trim();
  const email = document.getElementById('r-email').value.trim();
  if (!name || !email) { toast('Remplissez tous les champs', 'error'); return; }
  if (!selected) return;

  setLoad('btn-reg', 'lbl-reg', 'spn-reg', true, 'Inscription…');

  try {
    const res = await fetch('events/register', {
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
      btnEl.style.background = 'rgba(255,255,255,0.05)';
      btnEl.style.color = 'var(--text-muted)';
      btnEl.style.border = '1px solid var(--border-glass)';
      toast(`🎉 ${selected.title} est maintenant complet !`, 'info');
    }
    if (pct >= 80 && pct < 100) {
      toast(`⚠️ Alerte : ${selected.title} est à ${pct}% — email envoyé à l'organisateur`, 'info');
    }

    closeReg();
    toast('Inscription réussie ! Votre ticket PDF a été envoyé par email.', 'success');

  } catch (err) {
    toast('Erreur réseau, veuillez réessayer.', 'error');
  }

  setLoad('btn-reg', 'lbl-reg', 'spn-reg', false, "S'inscrire & recevoir le ticket PDF");
}

// ── CREATE ───────────────────────────────────────────────────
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
    const res = await fetch('api/events/create', {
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

// ── DASHBOARD ────────────────────────────────────────────────
function startDash() {
  fetchStats();
  if (dashTimer) clearInterval(dashTimer);
  dashTimer = setInterval(fetchStats, 30000);
}

async function fetchStats() {
  if (retryTimer) { clearTimeout(retryTimer); retryTimer = null; }

  try {
    const res = await fetch('api/stats');
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const json = await res.json();
    if (!json.success) throw new Error(json.message);

    anim('d-total', json.total);
    anim('d-new',   json.new24);
    anim('h-new24', json.new24);
    document.getElementById('d-taux').textContent  = json.taux + '%';
    document.getElementById('d-alert').textContent = json.alerts;

    // Top 3
    document.getElementById('top-list').innerHTML = (json.top3 || []).map((e, i) => {
      const bar = e.pct >= 100 ? '#ef4444' : e.pct >= 80 ? '#f59e0b' : '#3b82f6';
      const badgeBg = e.pct >= 100 ? 'rgba(239,68,68,0.1)' : e.pct >= 80 ? 'rgba(245,158,11,0.1)' : 'rgba(59,130,246,0.1)';
      const badgeTx = e.pct >= 100 ? '#ef4444' : e.pct >= 80 ? '#f59e0b' : '#60a5fa';
      return `
      <div class="top-item">
        <span class="top-index">0${i + 1}</span>
        <div class="top-item-content">
          <p class="top-item-title">${e.title}</p>
          <div class="cap-bar"><div class="cap-bar-fill" style="width:${e.pct}%; background:${bar}"></div></div>
        </div>
        <span class="badge" style="background:${badgeBg}; color:${badgeTx}">${e.pct}%</span>
      </div>`;
    }).join('');

    // Toast si un événement vient de passer à 100%
    if (json.justFull && json.justFull.length) {
      json.justFull.forEach(title => toast(`🎉 "${title}" est maintenant complet !`, 'info'));
    }

    document.getElementById('last-update').textContent = 'Mis à jour à ' + json.updatedAt;

  } catch (err) {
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
  
  anim('h-total',    total);
  anim('h-inscrits', inscrits);
  anim('h-complets', complets);
}

// ── DEBOUNCE SEARCH ──────────────────────────────────────────
function debounceSearch() {
  clearTimeout(debTimer);
  debTimer = setTimeout(loadEvents, 400);
}

// ── LOGIN ────────────────────────────────────────────────────
async function doLogin() {
  const email = document.getElementById('login-email').value.trim();
  const pass  = document.getElementById('login-password').value.trim();
  if (!email || !pass) { toast('Remplissez email et mot de passe', 'error'); return; }

  try {
    const res  = await fetch('auth/login', {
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

function fakeLogin() { doLogin(); }

function openLogin() { document.getElementById('modal-login').classList.remove('hidden'); }

// ── UTILS ────────────────────────────────────────────────────
function showSkeletons() {
  document.getElementById('events-grid').innerHTML = Array(3).fill(`
    <div class="event-card">
      <div class="skeleton skeleton-bar-top"></div>
      <div class="event-card-body">
        <div class="skeleton" style="height:14px; width:60px; margin-bottom:12px;"></div>
        <div class="skeleton" style="height:24px; width:80%; margin-bottom:12px;"></div>
        <div class="skeleton" style="height:14px; width:40%; margin-bottom:8px;"></div>
        <div class="skeleton" style="height:14px; width:50%; margin-bottom:18px;"></div>
        <div class="skeleton" style="height:60px; width:100%; margin-bottom:24px;"></div>
        <div class="skeleton" style="height:40px; width:100%;"></div>
      </div>
    </div>`).join('');
}

function toast(msg, type = 'info') {
  const c = document.getElementById('toast-container');
  const t = document.createElement('div');
  t.className   = `toast ${type}`;
  t.textContent = msg;
  c.appendChild(t);
  setTimeout(() => {
    t.style.cssText = 'opacity:0; transform:translateX(120%); transition:all .3s';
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

// ── INIT ─────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  loadEvents();
  fetchStats();

  document.getElementById('modal-reg').addEventListener('click',
    e => { if (e.target === e.currentTarget) closeReg(); });
  document.getElementById('modal-login').addEventListener('click',
    e => { if (e.target === e.currentTarget) e.currentTarget.classList.add('hidden'); });
});
