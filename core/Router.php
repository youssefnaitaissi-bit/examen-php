<?php
// ============================================================
//  EventHub Pro — Routeur minimaliste
//  core/Router.php
//
//  Principe : un seul point d'entrée (public/index.php) reçoit
//  toutes les requêtes (via .htaccess). Le Router lit l'URL,
//  cherche une route correspondante, et instancie le bon
//  Controller + la bonne méthode.
//
//  Format d'une route : ['METHOD', '/chemin', 'Controller@méthode']
// ============================================================

class Router
{
    /** @var array[] Liste des routes enregistrées */
    private array $routes = [];

    // ── Enregistrement ────────────────────────────────────────

    public function get(string $path, string $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, string $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function any(string $path, string $handler): void
    {
        $this->add('ANY', $path, $handler);
    }

    private function add(string $method, string $path, string $handler): void
    {
        $this->routes[] = [
            'method'  => strtoupper($method),
            'path'    => $path,
            'handler' => $handler,
        ];
    }

    // ── Dispatching ───────────────────────────────────────────

    /**
     * Analyse l'URL courante et appelle le contrôleur correspondant.
     * Retourne 404 si aucune route ne correspond.
     */
    public function dispatch(): void
    {
        if (php_sapi_name() === 'cli') {
            return;
        }
        $uri    = strtok($_SERVER['REQUEST_URI'] ?? '/', '?'); // ignorer query string
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        // Gérer les installations dans des sous-dossiers (ex: /eventhub2%20-%20Copy/ ou /eventhub2%20-%20Copy/public/)
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $basePath = dirname($scriptName); // ex: /eventhub2 - Copy/public
        
        // Si le chemin se termine par /public, on prend la version parente aussi pour tolérer les deux accès
        $basePathParent = dirname($basePath); // ex: /eventhub2 - Copy
        
        // On décode l'URI pour gérer les espaces encodés (%20)
        $uriDecoded = rawurldecode($uri);
        
        // On nettoie l'URI en retirant les préfixes de sous-dossiers
        if ($basePath !== '/' && $basePath !== '\\' && strpos($uriDecoded, $basePath) === 0) {
            $uriDecoded = substr($uriDecoded, strlen($basePath));
        } elseif ($basePathParent !== '/' && $basePathParent !== '\\' && strpos($uriDecoded, $basePathParent) === 0) {
            $uriDecoded = substr($uriDecoded, strlen($basePathParent));
        }
        
        // S'assurer que l'URI commence par /
        if ($uriDecoded === '' || $uriDecoded[0] !== '/') {
            $uriDecoded = '/' . $uriDecoded;
        }
        
        $uri = $uriDecoded;

        // Gérer les requêtes OPTIONS (CORS preflight)
        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        foreach ($this->routes as $route) {
            if (($route['method'] === $method || $route['method'] === 'ANY')
                && $this->matchPath($route['path'], $uri, $params))
            {
                $this->call($route['handler'], $params);
                return;
            }
        }

        // Aucune route trouvée → 404
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Route introuvable.']);
    }

    /**
     * Vérifie si l'URI correspond au pattern de route.
     * Supporte les segments dynamiques : /events/:id
     */
    private function matchPath(string $pattern, string $uri, ?array &$params): bool
    {
        $params  = [];
        $pattern = rtrim($pattern, '/') ?: '/';
        $uri     = rtrim($uri, '/')     ?: '/';

        // Convertir :param en groupe de capture regex
        $regex = preg_replace('#:([a-zA-Z_]+)#', '(?P<$1>[^/]+)', $pattern);
        $regex = '#^' . $regex . '$#';

        if (preg_match($regex, $uri, $matches)) {
            // Extraire uniquement les paramètres nommés
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            return true;
        }

        return false;
    }

    /**
     * Instancie le contrôleur et appelle la méthode.
     * Format handler : 'NomController@nomMethode'
     */
    private function call(string $handler, array $params = []): void
    {
        [$class, $method] = explode('@', $handler, 2);

        if (!class_exists($class)) {
            throw new RuntimeException("Contrôleur introuvable : {$class}");
        }

        $controller = new $class();

        if (!method_exists($controller, $method)) {
            throw new RuntimeException("Méthode introuvable : {$class}@{$method}");
        }

        // Passer les paramètres URL à la méthode
        $controller->$method($params);
    }
}
