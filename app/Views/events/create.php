<section id="sec-create" class="section hidden">
  <div class="form-container">
    <div class="form-header">
      <h2 class="section-title">Créer un événement</h2>
      <p class="section-subtitle">Les champs marqués * sont obligatoires.</p>
    </div>

    <div class="form-card">
      <div class="form-group">
        <label class="form-label">Titre *</label>
        <input type="text" id="f-title" class="form-input" placeholder="Ex : DevFest Marrakech 2025" />
      </div>
      
      <div class="form-group">
        <label class="form-label">Description *</label>
        <textarea id="f-desc" rows="3" class="form-input form-textarea" placeholder="Décrivez votre événement…"></textarea>
      </div>
      
      <div class="form-row">
        <div class="form-group col-6">
          <label class="form-label">Date *</label>
          <input type="datetime-local" id="f-date" class="form-input" />
        </div>
        <div class="form-group col-6">
          <label class="form-label">Lieu *</label>
          <input type="text" id="f-lieu" class="form-input" placeholder="Ex : ENSA Marrakech" />
        </div>
      </div>
      
      <div class="form-row">
        <div class="form-group col-6">
          <label class="form-label">Capacité *</label>
          <input type="number" id="f-cap" min="1" class="form-input" placeholder="50" />
        </div>
        <div class="form-group col-6">
          <label class="form-label">Catégorie *</label>
          <select id="f-cat" class="form-input">
            <option value="">— Choisir —</option>
            <option value="tech">Tech</option>
            <option value="design">Design</option>
            <option value="business">Business</option>
            <option value="science">Science</option>
          </select>
        </div>
      </div>
      
      <div class="form-group">
        <label class="form-label">Email organisateur *</label>
        <input type="email" id="f-email" class="form-input" placeholder="organisateur@example.ma" />
      </div>

      <!-- Premium Alert Info -->
      <div class="info-alert">
        <p class="alert-title">🔒 Validation Côté Serveur &amp; Sécurisation</p>
        <p class="alert-desc">Chaque création d'événement fait l'objet d'une validation exhaustive de ses entrées côté serveur et d'une persistance SQL sécurisée via les requêtes préparées PDO.</p>
      </div>

      <button onclick="submitCreate()" class="btn btn-accent btn-full btn-loader" id="btn-create">
        <span id="lbl-create">Créer l'événement</span>
        <span id="spn-create" class="spinner hidden"></span>
      </button>
    </div>
  </div>
</section>
