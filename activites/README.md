# Exercices complémentaires

Ces fichiers conservent les exercices PHP des parties I/II. Ils utilisent les deux comptes limités du labo : `sqli_vuln` pour les exemples vulnérables et `sqli_secure` pour les versions corrigées. Aucun script ne se connecte en `root`.

Avec Docker démarré, les pages sont disponibles sous `http://127.0.0.1:8080/activites/`. La démonstration de hachage de mots de passe est réservée à la ligne de commande :

```bash
docker compose exec app php /var/www/html/public/activites/hash_passwords.php
```

Les identifiants utilisés sont ceux définis dans le fichier `.env` local, créé à partir de `.env.example`.
