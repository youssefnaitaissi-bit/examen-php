<section id="sec-dashboard" class="section hidden">
  <div class="section-header">
    <div>
      <h2 class="section-title">Dashboard Organisateur</h2>
      <p class="section-subtitle">Mise à jour automatique toutes les <span class="text-highlight">30s</span></p>
    </div>
    <div class="status-indicator">
      <div class="live-pulse"></div>
      <span id="last-update" class="status-text">En attente…</span>
    </div>
  </div>

  <!-- KPI Grid -->
  <div class="kpi-grid">
    <div class="kpi-card">
      <p class="kpi-label">Total inscrits</p>
      <div class="kpi-val" id="d-total">—</div>
      <p class="kpi-sub">tous événements</p>
    </div>
    <div class="kpi-card">
      <p class="kpi-label">Nouvelles 24h</p>
      <div class="kpi-val text-green" id="d-new">—</div>
      <p class="kpi-sub">inscriptions récentes</p>
    </div>
    <div class="kpi-card">
      <p class="kpi-label">Taux moyen</p>
      <div class="kpi-val text-amber" id="d-taux">—</div>
      <p class="kpi-sub">de remplissage</p>
    </div>
    <div class="kpi-card">
      <p class="kpi-label">Alertes 80%</p>
      <div class="kpi-val text-red" id="d-alert">—</div>
      <p class="kpi-sub">seuil atteint</p>
    </div>
  </div>

  <!-- Top 3 -->
  <div class="top-events-container">
    <h3 class="top-events-title">Top 3 — Événements les plus remplis</h3>
    <div id="top-list" class="top-list"></div>
  </div>

  <!-- Premium Instruction Alert -->
  <div class="info-alert info-alert-blue">
    <p class="alert-title">📊 Visualisation de Données Premium</p>
    <p class="alert-desc">Les données ci-dessus sont synchronisées en temps réel avec le serveur. La notification de saturation à 80% génère un rapport PDF complet intégrant des graphiques vectoriels natifs en PHP.</p>
  </div>
</section>
