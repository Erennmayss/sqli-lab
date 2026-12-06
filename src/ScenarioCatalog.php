<?php

declare(strict_types=1);

namespace App;

/**
 * Catalogue descriptif et pédagogique des 7 scénarios obligatoires de SQLi-LAB.
 */
final class ScenarioCatalog
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'auth' => [
                'id' => 'auth',
                'number' => 1,
                'title' => 'Authentification SQLi',
                'short_title' => 'Authentification',
                'tp_activity' => 'Activité 4',
                'entry_point' => 'POST /api/scenario.php?scenario=auth',
                'virtual_endpoint' => 'POST /v1/auth/login',
                'target_table' => 'users_vuln / users_secure',
                'severity' => 'Critique',
                'description' => "Contournement d'un formulaire de connexion lorsque le nom d'utilisateur et le mot de passe sont interpolés directement dans une requête SQL.",
                'fields' => [
                    ['name' => 'username', 'label' => "Nom d'utilisateur", 'type' => 'text', 'placeholder' => "Ex: admin ou ' OR '1'='1' -- ", 'default' => 'admin'],
                    ['name' => 'password', 'label' => 'Mot de passe', 'type' => 'text', 'placeholder' => 'Ex: AdminLab2026!', 'default' => 'AdminLab2026!'],
                ],
                'examples' => [
                    ['label' => 'Connexion légitime (admin)', 'kind' => 'normal', 'values' => ['username' => 'admin', 'password' => 'AdminLab2026!']],
                    ['label' => 'Connexion légitime (sara)', 'kind' => 'normal', 'values' => ['username' => 'sara', 'password' => 'SaraLab2026!']],
                    ['label' => 'Bypass universel (OR 1=1)', 'kind' => 'attack', 'values' => ['username' => "' OR '1'='1' -- ", 'password' => 'nimporte']],
                    ['label' => 'Bypass compte admin (commentaire)', 'kind' => 'attack', 'values' => ['username' => "admin' -- ", 'password' => 'wrong']],
                ],
                'vulnerable_code' => "\$sql = \"SELECT id, username, role FROM users_vuln WHERE username = '\$username' AND password = '\$password'\";\n\$user = \$vulnPdo->query(\$sql)->fetch();",
                'secure_code' => "\$stmt = \$securePdo->prepare('SELECT id, username, role, password_hash FROM users_secure WHERE username = :username');\n\$stmt->execute(['username' => \$username]);\n\$user = \$stmt->fetch();\nif (\$user && password_verify(\$password, \$user['password_hash'])) { session_regenerate_id(true); }",
                'protection_explanation' => "La requête préparée sépare strictement la structure SQL du nom d'utilisateur. Les mots de passe ne sont jamais stockés ni comparés en SQL en clair : ils sont vérifiés côté PHP avec password_verify() contre une empreinte bcrypt (password_hash), puis la session est régénérée pour éviter la fixation de session.",
                'key_takeaways' => [
                    "Le commentaire '-- ' (avec espace final en MySQL) neutralise la vérification du mot de passe.",
                    'Les requêtes préparées PDO empêchent toute interprétation des apostrophes comme délimiteurs SQL.',
                    'password_hash() et password_verify() protègent les secrets même en cas de fuite de table.',
                ],
            ],
            'numeric' => [
                'id' => 'numeric',
                'number' => 2,
                'title' => 'Injection numérique',
                'short_title' => 'Injection numérique',
                'tp_activity' => 'Activités 1, 2 & 3',
                'entry_point' => 'POST /api/scenario.php?scenario=numeric',
                'virtual_endpoint' => 'GET /v1/students?id=...',
                'target_table' => 'students',
                'severity' => 'Élevée',
                'description' => "Concaténation directe d'un identifiant supposé entier dans une clause WHERE numérique, permettant d'élargir la sélection avec OR 1=1 sans même utiliser d'apostrophe.",
                'fields' => [
                    ['name' => 'id', 'label' => 'Identifiant étudiant (id)', 'type' => 'text', 'placeholder' => 'Ex: 1 ou 1 OR 1=1', 'default' => '1'],
                ],
                'examples' => [
                    ['label' => 'ID valide (1)', 'kind' => 'normal', 'values' => ['id' => '1']],
                    ['label' => 'ID valide (2)', 'kind' => 'normal', 'values' => ['id' => '2']],
                    ['label' => 'Injection booléenne (1 OR 1=1)', 'kind' => 'attack', 'values' => ['id' => '1 OR 1=1']],
                    ['label' => 'Entrée alphabétique (abc)', 'kind' => 'attack', 'values' => ['id' => 'abc']],
                ],
                'vulnerable_code' => "\$sql = \"SELECT id, name, email, department FROM students WHERE id = \$id\";\n\$students = \$vulnPdo->query(\$sql)->fetchAll();",
                'secure_code' => "\$idInt = filter_var(\$id, FILTER_VALIDATE_INT);\nif (\$idInt === false || \$idInt < 1) { http_response_code(400); }\n\$stmt = \$securePdo->prepare('SELECT id, name, email, department FROM students WHERE id = :id');\n\$stmt->bindValue(':id', \$idInt, PDO::PARAM_INT);\n\$stmt->execute();",
                'protection_explanation' => "La défense combine une validation stricte côté serveur (entier positif via filter_var) et une requête préparée PDO typée (PDO::PARAM_INT). La validation rejette les entrées hors domaine métier, tandis que PDO garantit structurellement qu'aucune syntaxe SQL ne peut être injectée.",
                'key_takeaways' => [
                    'En contexte numérique, aucune quote simple n’est nécessaire pour injecter OR 1=1.',
                    'filter_var(..., FILTER_VALIDATE_INT) + requête préparée forment une défense en profondeur.',
                ],
            ],
            'union' => [
                'id' => 'union',
                'number' => 3,
                'title' => 'UNION-based SQLi',
                'short_title' => 'UNION SQLi',
                'tp_activity' => 'Activité 5',
                'entry_point' => 'POST /api/scenario.php?scenario=union',
                'virtual_endpoint' => 'GET /v1/products?category_id=...',
                'target_table' => 'products',
                'severity' => 'Critique',
                'description' => "Exploitation de l'opérateur SQL UNION SELECT pour fusionner des résultats arbitraires ou extraire des données d'autres tables accessibles au compte MySQL.",
                'fields' => [
                    ['name' => 'category_id', 'label' => 'Identifiant catégorie (category_id)', 'type' => 'text', 'placeholder' => "Ex: 1 ou -1 UNION SELECT 101, 'Produit fictif', 99.99", 'default' => '1'],
                ],
                'examples' => [
                    ['label' => 'Catégorie valide (1)', 'kind' => 'normal', 'values' => ['category_id' => '1']],
                    ['label' => 'Ligne synthétique UNION', 'kind' => 'attack', 'values' => ['category_id' => "-1 UNION SELECT 101, 'Produit fictif', 99.99"]],
                    ['label' => 'Extraction users_vuln', 'kind' => 'attack', 'values' => ['category_id' => '-1 UNION SELECT id, username, 0.00 FROM users_vuln']],
                    ['label' => 'Tentative table protégée (users_secure)', 'kind' => 'attack', 'values' => ['category_id' => '-1 UNION SELECT id, username, 0.00 FROM users_secure']],
                ],
                'vulnerable_code' => "\$sql = \"SELECT id, name, price FROM products WHERE category_id = \$categoryId\";\n\$products = \$vulnPdo->query(\$sql)->fetchAll();",
                'secure_code' => "\$catId = filter_var(\$categoryId, FILTER_VALIDATE_INT);\nif (\$catId === false || \$catId < 1) { http_response_code(400); }\n\$stmt = \$securePdo->prepare('SELECT id, name, price FROM products WHERE category_id = :category_id');\n\$stmt->bindValue(':category_id', \$catId, PDO::PARAM_INT);\n\$stmt->execute();",
                'protection_explanation' => "La validation entière et la liaison PDO::PARAM_INT empêchent toute clause UNION d'entrer dans l'arbre syntaxique SQL. De plus, le compte MySQL restreint sqli_vuln bloque même en mode vulnérable l'accès aux tables sensibles comme users_secure ou audit_logs (principe du moindre privilège).",
                'key_takeaways' => [
                    'UNION SELECT exige le même nombre de colonnes que le SELECT initial (ici 3).',
                    'Le moindre privilège MySQL limite le rayon d’impact même si une faille applicative existait.',
                ],
            ],
            'errors' => [
                'id' => 'errors',
                'number' => 4,
                'title' => 'Injection basée sur les erreurs',
                'short_title' => 'Error-based SQLi',
                'tp_activity' => 'Activité 6',
                'entry_point' => 'POST /api/scenario.php?scenario=errors',
                'virtual_endpoint' => 'GET /v1/products/search?name=...',
                'target_table' => 'products',
                'severity' => 'Élevée',
                'description' => "Propagation brute d'exceptions PDO/MySQL vers le navigateur, révélant la syntaxe de la requête ou des métadonnées via des fonctions comme EXTRACTVALUE().",
                'fields' => [
                    ['name' => 'name', 'label' => 'Nom du produit (name)', 'type' => 'text', 'placeholder' => "Ex: Laptop Pro ou '", 'default' => 'Laptop Pro'],
                ],
                'examples' => [
                    ['label' => 'Recherche valide (Laptop Pro)', 'kind' => 'normal', 'values' => ['name' => 'Laptop Pro']],
                    ['label' => 'Rupture de syntaxe (apostrophe)', 'kind' => 'attack', 'values' => ['name' => "'"]],
                    ['label' => 'Erreur XPath (EXTRACTVALUE)', 'kind' => 'attack', 'values' => ['name' => "' AND EXTRACTVALUE(1, CONCAT(0x7e, DATABASE())) -- "]],
                    ['label' => 'Condition vraie sans erreur (OR 1=1)', 'kind' => 'attack', 'values' => ['name' => "' OR '1'='1' -- "]],
                ],
                'vulnerable_code' => "try {\n    \$sql = \"SELECT id, name, price FROM products WHERE name = '\$name'\";\n    \$rows = \$vulnPdo->query(\$sql)->fetchAll();\n} catch (PDOException \$e) {\n    // Dangereux : renvoie les détails SQL au client\n}",
                'secure_code' => "\$stmt = \$securePdo->prepare('SELECT id, name, price FROM products WHERE name = :name');\n\$stmt->execute(['name' => \$name]);\n// Toute exception imprévue est journalisée côté serveur uniquement (logs/sql-errors.log)",
                'protection_explanation' => "Important : masquer les messages d'erreur côté client ne corrige JAMAIS une injection SQL (l'attaquant passe simplement en mode aveugle). La véritable correction est la requête préparée PDO qui empêche l'apostrophe de casser la requête, couplée à un message générique client et un journal technique serveur.",
                'key_takeaways' => [
                    "Les erreurs SQL révèlent le SGBD, la syntaxe environnante et parfois des données (EXTRACTVALUE).",
                    "Masquer l'erreur sans requête préparée transforme seulement une Error-based en Blind SQLi.",
                ],
            ],
            'blind_boolean' => [
                'id' => 'blind_boolean',
                'number' => 5,
                'title' => 'Blind SQLi booléenne',
                'short_title' => 'Blind Booléenne',
                'tp_activity' => 'Activité 7',
                'entry_point' => 'POST /api/scenario.php?scenario=blind_boolean',
                'virtual_endpoint' => 'GET /v1/products/exists?query=...',
                'target_table' => 'products',
                'severity' => 'Élevée',
                'description' => "Aucune donnée ni erreur SQL n'est affichée : la réponse se limite à « Produit trouvé » ou « Produit introuvable ». Une condition injectée permet toutefois de déduire des faits vrai/faux bit par bit.",
                'fields' => [
                    ['name' => 'query', 'label' => 'Nom exact du produit à vérifier', 'type' => 'text', 'placeholder' => "Ex: Laptop Pro ou ' OR 1=1 -- ", 'default' => 'Laptop Pro'],
                ],
                'examples' => [
                    ['label' => 'Produit existant (Laptop Pro)', 'kind' => 'normal', 'values' => ['query' => 'Laptop Pro']],
                    ['label' => 'Produit inexistant (Scanner)', 'kind' => 'normal', 'values' => ['query' => 'Scanner']],
                    ['label' => 'Oracle VRAI (OR 1=1)', 'kind' => 'attack', 'values' => ['query' => "' OR 1=1 -- "]],
                    ['label' => 'Oracle FAUX (OR 1=2)', 'kind' => 'attack', 'values' => ['query' => "' OR 1=2 -- "]],
                    ['label' => "Inférence nom DB (1ère lettre = 's')", 'kind' => 'attack', 'values' => ['query' => "' OR SUBSTRING(DATABASE(),1,1)='s' -- "]],
                ],
                'vulnerable_code' => "\$sql = \"SELECT id FROM products WHERE name = '\$query' LIMIT 1\";\n\$found = (bool) \$vulnPdo->query(\$sql)->fetch();\necho \$found ? 'Produit trouvé' : 'Produit introuvable';",
                'secure_code' => "\$stmt = \$securePdo->prepare('SELECT id FROM products WHERE name = :name LIMIT 1');\n\$stmt->execute(['name' => \$query]);\n\$found = (bool) \$stmt->fetch();",
                'protection_explanation' => "Même sans erreur ni tableau affiché, la différence de réponse binaire forme un oracle booléen. La requête préparée PDO force MySQL à rechercher littéralement la chaîne complète comme valeur de colonne name : les expressions booléennes injectées ne sont jamais évaluées.",
                'key_takeaways' => [
                    "Une application silencieuse sans erreur reste vulnérable si elle concatène les entrées.",
                    "L'Observatoire Blind permet de comparer directement les paires VRAI / FAUX.",
                ],
            ],
            'blind_time' => [
                'id' => 'blind_time',
                'number' => 6,
                'title' => 'Blind SQLi temporelle',
                'short_title' => 'Blind Temporelle',
                'tp_activity' => 'Activité 8',
                'entry_point' => 'POST /api/scenario.php?scenario=blind_time',
                'virtual_endpoint' => 'GET /v1/products/ping?query=...',
                'target_table' => 'products',
                'severity' => 'Élevée',
                'description' => "La réponse HTTP est strictement identique dans tous les cas, mais l'injection d'un délai conditionnel SLEEP(1) (plafonné au laboratoire) trahit la vérité d'une condition via la latence.",
                'fields' => [
                    ['name' => 'query', 'label' => 'Paramètre de recherche', 'type' => 'text', 'placeholder' => "Ex: Laptop Pro ou ' OR IF(1=1, SLEEP(1), 0) -- ", 'default' => 'Laptop Pro'],
                ],
                'examples' => [
                    ['label' => 'Requête normale (sans délai)', 'kind' => 'normal', 'values' => ['query' => 'Laptop Pro']],
                    ['label' => 'Condition VRAIE avec SLEEP(1)', 'kind' => 'attack', 'values' => ['query' => "' OR IF(1=1, SLEEP(1), 0) -- "]],
                    ['label' => 'Condition FAUSSE (pas de SLEEP)', 'kind' => 'attack', 'values' => ['query' => "' OR IF(1=2, SLEEP(1), 0) -- "]],
                    ['label' => "Inférence DB ('s' -> SLEEP(1))", 'kind' => 'attack', 'values' => ['query' => "' OR IF(SUBSTRING(DATABASE(),1,1)='s', SLEEP(1), 0) -- "]],
                ],
                'vulnerable_code' => "// Plafond laboratoire : MAX_EXECUTION_TIME = 2500 ms\n\$sql = \"SELECT id FROM products WHERE name = '\$query' LIMIT 1\";\n\$vulnPdo->query(\$sql)->fetch(); // Réponse générique constante",
                'secure_code' => "\$stmt = \$securePdo->prepare('SELECT id FROM products WHERE name = :name LIMIT 1');\n\$stmt->execute(['name' => \$query]);\n// SLEEP() n'est jamais exécuté : la chaîne reste une donnée littérale",
                'protection_explanation' => "Les mesures temporelles doivent être répétées pour distinguer un vrai signal SQLi (ici +1000 ms) du bruit réseau ou CPU. Avec une requête préparée PDO, SLEEP(1) n'est jamais interprété comme une fonction MySQL : la latence reste normale (~1-10 ms).",
                'key_takeaways' => [
                    'Le laboratoire limite le temps d’exécution MySQL (max_execution_time = 2500 ms) pour éviter tout blocage.',
                    'Utilisez la mesure répétée dans l’Observatoire Blind pour observer moyenne, min et max réels.',
                ],
            ],
            'order_by' => [
                'id' => 'order_by',
                'number' => 7,
                'title' => 'Injection dans ORDER BY',
                'short_title' => 'ORDER BY SQLi',
                'tp_activity' => 'Activité 9',
                'entry_point' => 'POST /api/scenario.php?scenario=order_by',
                'virtual_endpoint' => 'GET /v1/products?sort=...&direction=...',
                'target_table' => 'products',
                'severity' => 'Moyenne à Élevée',
                'description' => "PDO ne peut pas lier un nom de colonne ou une direction de tri (ASC/DESC) via des paramètres : une interpolation directe permet d'injecter des expressions conditionnelles dans ORDER BY.",
                'fields' => [
                    ['name' => 'sort', 'label' => 'Colonne de tri (sort)', 'type' => 'text', 'placeholder' => 'Ex: name, price ou (CASE WHEN (1=1) THEN price ELSE name END)', 'default' => 'name'],
                    ['name' => 'direction', 'label' => 'Direction (ASC / DESC)', 'type' => 'text', 'placeholder' => 'ASC ou DESC', 'default' => 'ASC'],
                ],
                'examples' => [
                    ['label' => 'Tri légitime (price DESC)', 'kind' => 'normal', 'values' => ['sort' => 'price', 'direction' => 'DESC']],
                    ['label' => 'Tri légitime (name ASC)', 'kind' => 'normal', 'values' => ['sort' => 'name', 'direction' => 'ASC']],
                    ['label' => 'Expression conditionnelle (CASE WHEN)', 'kind' => 'attack', 'values' => ['sort' => '(CASE WHEN (1=1) THEN price ELSE name END)', 'direction' => 'ASC']],
                    ['label' => 'Colonne inexistante / syntaxe injectée', 'kind' => 'attack', 'values' => ['sort' => 'id DESC, (SELECT 1)', 'direction' => 'ASC']],
                ],
                'vulnerable_code' => "\$sql = \"SELECT id, name, price FROM products ORDER BY \$sort \$direction\";\n\$products = \$vulnPdo->query(\$sql)->fetchAll();",
                'secure_code' => "\$allowedCols = ['id' => 'id', 'name' => 'name', 'price' => 'price'];\n\$allowedDirs = ['ASC' => 'ASC', 'DESC' => 'DESC'];\nif (!isset(\$allowedCols[\$sort], \$allowedDirs[strtoupper(\$direction)])) { http_response_code(400); }\n\$col = \$allowedCols[\$sort]; \$dir = \$allowedDirs[strtoupper(\$direction)];\n\$stmt = \$securePdo->query(\"SELECT id, name, price FROM products ORDER BY {\$col} {\$dir}\");",
                'protection_explanation' => "Les marqueurs PDO (:param) ne s'appliquent qu'aux valeurs scalaires, jamais aux identifiants SQL (tables, colonnes) ni aux mots-clés (ASC, DESC). La seule protection structurelle est une liste blanche stricte (table associative fermée côté serveur) rejetant toute entrée hors catalogue autorisé.",
                'key_takeaways' => [
                    'Une liste blanche valide uniquement les valeurs connues et sûres, à l’inverse d’une liste noire contournable.',
                    'Les valeurs utilisées dans la requête proviennent directement du tableau associatif serveur, jamais de $_GET/$_POST.',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $id): ?array
    {
        $all = self::all();
        return $all[$id] ?? null;
    }
}
