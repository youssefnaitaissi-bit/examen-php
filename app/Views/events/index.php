<section id="sec-events" class="section">
  <!-- Filtres -->
  <div class="filters-container">
    <div class="search-box">
      <svg class="search-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
      </svg>
      <input id="search-input" type="text" placeholder="Rechercher un événement…"
        class="form-input search-input" oninput="debounceSearch()" />
    </div>
    
    <div class="select-filters">
      <select id="filter-cat" class="form-input select-input" onchange="loadEvents()">
        <option value="">Toutes catégories</option>
        <option value="tech">Tech</option>
        <option value="design">Design</option>
        <option value="business">Business</option>
        <option value="science">Science</option>
      </select>
      <select id="filter-places" class="form-input select-input" onchange="loadEvents()">
        <option value="">Toutes places</option>
        <option value="1">Avec places dispo</option>
      </select>
    </div>
  </div>

  <!-- Tabs -->
  <div class="tabs-container">
    <button class="tab-btn active" onclick="filterTab('all',this)">Tous</button>
    <button class="tab-btn" onclick="filterTab('upcoming',this)">À venir</button>
    <button class="tab-btn" onclick="filterTab('full',this)">Complets</button>
  </div>

  <!-- Grid -->
  <div id="events-grid" class="events-grid"></div>

  <!-- Premium Instruction Alert -->
  <div class="info-alert">
    <p class="alert-title">✨ Architecture MVC Proactive</p>
    <p class="alert-desc">Cette interface est connectée à l'API MVC sécurisée via des requêtes AJAX asynchrones. Tous les accès aux données sont protégés contre les injections SQL par des requêtes préparées PDO.</p>
  </div>
</section>
