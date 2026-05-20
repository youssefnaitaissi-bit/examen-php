<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($title ?? 'EventHub Pro') ?></title>
  <meta name="description" content="Découvrez et inscrivez-vous aux meilleurs événements technologiques, scientifiques et artistiques organisés par l'ENSA Marrakech. Réservation instantanée et rapports PDF." />
  <meta name="keywords" content="EventHub, ENSA Marrakech, événements, conférences, tech, workshop, Maroc, PHP, MVC" />
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar">
  <div class="nav-container">
    <div class="nav-logo">
      <div class="logo-icon">
        <svg class="icon-svg" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
        </svg>
      </div>
      <span class="logo-text">EventHub <span class="logo-accent">Pro</span></span>
    </div>
    
    <div class="nav-links">
      <button class="nav-link active" onclick="showSection('events',this)">Événements</button>
      <button class="nav-link" onclick="showSection('dashboard',this)">Dashboard</button>
      <button class="nav-link" onclick="showSection('create',this)">Créer</button>
    </div>
    
    <div class="nav-actions">
      <div class="live-indicator">
        <div class="live-dot"></div>
        <span class="live-text">Live</span>
      </div>
      <button onclick="openLogin()" class="btn btn-accent btn-sm btn-nav">Connexion</button>
    </div>
  </div>
</nav>

<!-- HERO -->
<header class="hero">
  <div class="hero-container">
    <div class="hero-content">
      <span class="hero-badge">
        MVP · Examen PHP Avancé · ENSA Marrakech
      </span>
      <h1 class="hero-title">
        Gérez vos<br/><span class="text-glow">événements</span><br/>intelligemment
      </h1>
      <p class="hero-subtitle">
        Plateforme premium de gestion d'événements — Inscriptions simplifiées, tickets PDF automatisés, notifications par email et statistiques en temps réel.
      </p>
      <div class="hero-buttons">
        <button onclick="showSection('events', document.querySelectorAll('.nav-link')[0])"
          class="btn btn-accent">Voir les événements →</button>
        <button onclick="showSection('create', document.querySelectorAll('.nav-link')[2])"
          class="btn btn-outline">+ Créer un événement</button>
      </div>
    </div>
    
    <!-- stats hero -->
    <div class="hero-stats">
      <div class="stat-card">
        <div class="stat-num" id="h-total">—</div>
        <div class="stat-label">Événements</div>
      </div>
      <div class="stat-card">
        <div class="stat-num" id="h-inscrits">—</div>
        <div class="stat-label">Inscrits</div>
      </div>
      <div class="stat-card">
        <div class="stat-num accent-color" id="h-complets">—</div>
        <div class="stat-label">Complets</div>
      </div>
      <div class="stat-card">
        <div class="stat-num teal-color" id="h-new24">—</div>
        <div class="stat-label">Nouvelles 24h</div>
      </div>
    </div>
  </div>
</header>

<main class="main-content">
