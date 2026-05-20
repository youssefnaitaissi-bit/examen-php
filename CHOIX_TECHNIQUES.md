# CHOIX TECHNIQUES — EventHub Pro MVC

## Architecture choisie : MVC natif PHP (sans framework)

---

## Structure du projet

```
eventhub/
├── core/
│   ├── Database.php        ← Singleton PDO (une seule connexion partagée)
│   ├── Controller.php      ← Classe abstraite parente de tous les contrôleurs
│   └── Router.php          ← Routeur minimaliste (dispatching URL → Controller)
│
├── app/
│   ├── Models/
│   │   ├── EventModel.php          ← UNIQUEMENT requêtes PDO sur events
│   │   ├── RegistrationModel.php   ← UNIQUEMENT requêtes PDO sur registrations
│   │   └── UserModel.php           ← UNIQUEMENT requêtes PDO sur users
│   │
│   ├── Controllers/
│   │   ├── EventController.php         ← Logique métier événements + stats
│   │   ├── RegistrationController.php  ← Logique inscription + désinscription
│   │   ├── MailController.php          ← Logique envoi emails PHPMailer
│   │   ├── PdfController.php           ← Logique génération PDF TCPDF
│   │   └── AuthController.php          ← Logique authentification + sessions
│   │
│   └── Views/
│       ├── events/index.php    ← Vue liste événements
│       ├── events/create.php   ← Vue formulaire création
│       ├── dashboard/index.php ← Vue dashboard organisateur
│       └── layouts/
│           ├── header.php      ← Template partagé (head HTML)
│           └── footer.php      ← Template partagé (scripts)
│
└── public/
    ├── index.php   ← Point d'entrée UNIQUE (Front Controller)
    ├── .htaccess   ← Réécriture URL vers index.php
    └── assets/     ← Fichiers statiques (CSS, JS, images)
```

---

## Décisions d'architecture

### 1. Singleton PDO (`core/Database.php`)
**Pourquoi :** Une seule instance PDO est créée pour toute la durée de la requête.
Cela évite d'ouvrir plusieurs connexions MySQL coûteuses et garantit la cohérence
(toutes les classes partagent la même transaction implicite).

```php
// Usage dans n'importe quel Controller :
$this->db = Database::getInstance();
```

### 2. Contrôleur abstrait (`core/Controller.php`)
**Pourquoi :** Centralise les helpers communs à tous les contrôleurs :
- `json()` / `jsonSuccess()` / `jsonError()` → pas de répétition de `header()` partout
- `requireMethod()` → validation HTTP factoriée
- `readJson()` → lecture du body POST factoriée
- `requireAuth()` → vérification de session centralisée

Tous les contrôleurs héritent de `Controller` via `extends`.

### 3. Routeur URL (`core/Router.php`)
**Pourquoi :** Remplace les fichiers PHP éparpillés (`api/events.php`, `auth/login.php`…)
par des routes déclaratives lisibles en un seul endroit.
Supporte les segments dynamiques (`:id`, `:token`) et toutes les méthodes HTTP.

```php
$router->get('/unsubscribe/:token', 'RegistrationController@unsubscribe');
$router->post('/auth/login',        'AuthController@login');
```

### 4. Séparation stricte des responsabilités

| Couche      | Contient                          | Ne contient PAS               |
|-------------|-----------------------------------|-------------------------------|
| **Model**   | Requêtes PDO uniquement           | Logique métier, HTML, emails  |
| **Controller** | Validation, logique métier, orchestration | SQL direct, HTML inline |
| **View**    | HTML + affichage données          | PHP logique (if/foreach ok, SQL non) |

### 5. Rétrocompatibilité des anciennes URLs
Les anciens chemins (`api/events.php`, `events/register.php`, etc.) sont déclarés
comme routes aliases dans le Router. Le JS frontend (`app.js`) n'a pas besoin
d'être modifié — il continue à appeler les mêmes URLs.

---

## Anti-doublon alerte 80% (Partie 2.2)

**Problème :** Si plusieurs inscriptions arrivent en rafale, l'email d'alerte
pourrait être envoyé plusieurs fois pour le même événement.

**Solution choisie :** Flag `alert_sent` (colonne TINYINT) en base de données.
- Avant d'envoyer, on vérifie `SELECT alert_sent FROM events WHERE id = :id`
- Si `alert_sent = 1` → on ne renvoie pas
- On UPDATE le flag à 1 **avant** l'envoi (approche optimiste) pour éviter
  les race conditions dans des environnements à requêtes concurrentes

**Alternative envisagée :** Cache fichier (flag `.alert_sent_{id}`) — rejeté car
non transactionnel et ne survit pas au redémarrage du serveur.

---

## Choix bibliothèque PDF : TCPDF

**Justification :** TCPDF est déjà dans le `vendor/` via Composer. Il expose
des primitives de dessin vectoriel bas-niveau (`Rect`, `Line`, `SetFillColor`…)
qui permettent de générer le graphique en barres de la Page 3 **sans image externe**,
**sans JavaScript**, en PHP pur — comme demandé dans le défi technique.

Dompdf aurait été préférable pour des mises en page HTML→PDF complexes,
mais il n'offre pas les mêmes primitives de dessin vectoriel.

---

## Filtres dynamiques PDO (Partie 1.3)

**Approche :** Construction dynamique avec tableaux `$conditions[]` / `$params[]`.

```php
if ($kw !== '') {
    $conditions[] = 'e.title LIKE :kw';
    $params[':kw'] = '%' . $kw . '%';
}
// ... autres filtres
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$stmt  = $pdo->prepare($sql . $where);
$stmt->execute($params);
```

**Pourquoi :** Seule la structure SQL (clauses `AND`) est construite dynamiquement —
jamais les valeurs. Les valeurs passent exclusivement par les placeholders PDO,
rendant toute injection SQL impossible, même avec des combinaisons de filtres complexes.
