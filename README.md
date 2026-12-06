# SQLi-LAB

SQLi-LAB est un laboratoire pédagogique local pour comprendre les injections SQL et comparer des exemples vulnérables à leurs corrections. L’application utilise PHP natif, PDO, MySQL 8, Apache et Docker Compose.

> **Sécurité :** les exemples vulnérables sont intentionnels. Le labo est prévu uniquement pour une machine locale, avec les données fictives fournies. Ne l’expose pas à Internet et ne le déploie pas en production.

## Fonctionnalités

- Sept scénarios : authentification, injection numérique, `UNION`, erreurs SQL, blind booléenne, blind temporelle et `ORDER BY`.
- Modes **Vulnérable**, **Sécurisé** et comparaison **Attack vs Defense**, avec visualiseur de requête.
- Observatoire temporel, tests de régression, historique d’audit et export PDF.
- Défis pédagogiques, bouton de réinitialisation, thèmes sombre et clair.
- Exercices complémentaires dans `activites/`, accessibles sous `/activites/`.

## Prérequis

- Docker Desktop avec le moteur Linux démarré, ou Docker Engine.
- Docker Compose v2 (`docker compose`).
- Git pour cloner le dépôt.

PHP et MySQL n’ont pas besoin d’être installés sur l’ordinateur : ils tournent dans les conteneurs.

## Démarrage

Dans un terminal, clone le dépôt puis crée ta configuration locale :

```bash
git clone https://github.com/UTILISATEUR/sqli-lab.git
cd sqli-lab
cp .env.example .env
```

Sous PowerShell, remplace la dernière commande par :

```powershell
Copy-Item .env.example .env
```

`.env.example` contient des valeurs de démonstration. Pour un usage local, tu peux les garder ou les remplacer par tes propres mots de passe fictifs. **Ne publie jamais `.env`** : il contient les identifiants locaux de MySQL. Le fichier est ignoré par Git.

Construis et démarre les services :

```bash
docker compose up -d --build
docker compose ps
```

Quand `app` et `db` sont indiqués comme sains (`healthy`), ouvre [http://127.0.0.1:8080](http://127.0.0.1:8080).

Au premier démarrage, MySQL crée le schéma, les données fictives et les deux comptes applicatifs. Cela peut prendre quelques dizaines de secondes.

## Utilisation

Choisis un scénario dans le menu, saisis une valeur ou sélectionne un exemple, puis lance un mode. Le mode vulnérable montre le comportement de la requête concaténée ; le mode sécurisé applique validation, requête préparée ou liste blanche selon le scénario. Le panneau « Explication de la protection » s’ouvre au clic.

Les comptes fictifs du scénario d’authentification sont :

| Nom d’utilisateur | Mot de passe fictif |
| --- | --- |
| `admin` | `AdminLab2026!` |
| `sara` | `SaraLab2026!` |
| `guest` | `GuestLab2026!` |

## Vérification

Lance les tests fonctionnels et de sécurité dans le conteneur PHP :

```bash
docker compose exec app php /var/www/html/tests/run_tests.php
```

La page **Tests de régression** permet aussi de les lancer depuis l’interface.

## Arrêt et réinitialisation

Arrêter les conteneurs sans effacer les données :

```bash
docker compose down
```

Le bouton **Réinitialiser le Lab** restaure les données fictives. Pour supprimer aussi l’historique et reconstruire toute la base à neuf :

```bash
docker compose down -v
docker compose up -d --build
```

`down -v` efface les volumes Docker du projet, y compris les données fictives, l’audit et les résultats de tests.

## Architecture et isolation

- `public/` contient le site et ses API JSON ; `src/` contient le code PHP partagé.
- `database/init.sql` crée le schéma et insère les données fictives.
- `database/init-users.sh` crée deux comptes limités : `sqli_vuln` (lecture seule des tables de démonstration) et `sqli_secure` (requêtes sécurisées, audit, tests et remise à zéro contrôlée).
- MySQL est placé sur un réseau Docker interne sans port publié. Le port HTTP de l’application est lié uniquement à `127.0.0.1`.
- `.env` et les journaux locaux sont ignorés par Git ; seul `.env.example` doit être partagé.

## Dépannage

- **Docker inaccessible** : démarre Docker Desktop et vérifie que son moteur Linux fonctionne.
- **Le badge indique « Base dégradée »** : vérifie que les deux conteneurs sont `healthy` avec `docker compose ps`. Si tu as changé les mots de passe dans `.env` après le premier démarrage, MySQL conserve ceux du volume existant. Pour repartir avec une base fictive neuve, utilise les commandes `down -v` ci-dessus.
- **Le port 8080 est déjà utilisé** : change `APP_PORT=8080` dans `.env`, puis relance `docker compose up -d` et ouvre le nouveau port sur `127.0.0.1`.
- **Journaux techniques** : `docker compose exec app sh -lc 'tail -n 50 /var/www/html/logs/sql-errors.log'`.

## Publier le projet sur GitHub

Crée sur GitHub un dépôt vide nommé `sqli-lab`, puis, depuis le dossier du projet, exécute :

```bash
git init
git add .
git status --short
git check-ignore -v .env
git commit -m "Initialise SQLi-LAB"
git branch -M main
git remote add origin https://github.com/UTILISATEUR/sqli-lab.git
git push -u origin main
```

Remplace `UTILISATEUR` par ton nom de compte GitHub. Avant `git commit`, vérifie que `.env`, `sql-errors.log` et les journaux ne figurent pas dans `git status --short`. Seul `.env.example` est destiné au dépôt.
