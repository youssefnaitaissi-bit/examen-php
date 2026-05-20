</main>

<!-- MODAL INSCRIPTION -->
<div id="modal-reg" class="modal-overlay hidden">
  <div class="modal-box">
    <div class="modal-header">
      <div>
        <h3 class="modal-title" id="m-title">Inscription</h3>
        <p class="modal-subtitle" id="m-info">—</p>
      </div>
      <button onclick="closeReg()" class="modal-close-btn">✕</button>
    </div>
    
    <div class="modal-body">
      <div class="form-group">
        <label class="form-label">Nom complet *</label>
        <input id="r-name" type="text" class="form-input" placeholder="Votre nom" />
      </div>
      <div class="form-group">
        <label class="form-label">Email *</label>
        <input id="r-email" type="email" class="form-input" placeholder="votre@email.ma" />
      </div>
      
      <div class="modal-capacity-info">
        <div class="capacity-header">
          <span>Places restantes</span>
          <span id="m-places">—</span>
        </div>
        <div class="cap-bar"><div class="cap-bar-fill" id="m-bar" style="width:0%;"></div></div>
      </div>

      <!-- Info Alert inside modal -->
      <div class="info-alert info-alert-modal">
        <p class="alert-title">🎫 Billet PDF Nominatif</p>
        <p class="alert-desc">Votre billet nominatif vous sera envoyé instantanément par email au format PDF avec un QR-code vectoriel sécurisé.</p>
      </div>

      <button onclick="submitReg()" id="btn-reg" class="btn btn-accent btn-full btn-loader">
        <span id="lbl-reg">S'inscrire &amp; recevoir le ticket PDF</span>
        <span id="spn-reg" class="spinner hidden"></span>
      </button>
    </div>
  </div>
</div>

<!-- MODAL LOGIN -->
<div id="modal-login" class="modal-overlay hidden">
  <div class="modal-box modal-box-sm">
    <div class="modal-header">
      <h3 class="modal-title">Connexion Organisateur</h3>
      <button onclick="document.getElementById('modal-login').classList.add('hidden')" class="modal-close-btn">✕</button>
    </div>
    
    <div class="modal-body">
      <div class="form-group">
        <label class="form-label">Email</label>
        <input type="email" id="login-email" class="form-input" placeholder="admin@ensa.ma" />
      </div>
      <div class="form-group">
        <label class="form-label">Mot de passe</label>
        <input type="password" id="login-password" class="form-input" placeholder="••••••••" />
      </div>
      
      <div class="info-alert info-alert-blue">
        <p class="alert-desc">Authentification sécurisée basée sur les sessions PHP.</p>
      </div>
      
      <button onclick="fakeLogin()" class="btn btn-primary btn-full">Se connecter</button>
      <button onclick="document.getElementById('modal-login').classList.add('hidden')" class="btn btn-link btn-full">Annuler</button>
    </div>
  </div>
</div>

<div id="toast-container"></div>

<!-- FOOTER -->
<footer class="footer">
  <div class="footer-container">
    <div class="footer-left">
      <span class="footer-logo">EventHub Pro</span>
      <span class="footer-sep">·</span>
      <span class="footer-desc">MVP Examen PHP · 4ème Année · ENSA Marrakech · Univ. Cadi Ayyad</span>
    </div>
    <div class="footer-right">
      <span class="tech-tag">PDO</span>
      <span class="tech-tag">PHPMailer</span>
      <span class="tech-tag">TCPDF</span>
      <span class="tech-tag">Fetch API</span>
    </div>
  </div>
</footer>

<script src="assets/js/app.js" defer></script>
</body>
</html>
