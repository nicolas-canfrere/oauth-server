# Application Symfony

> **À remplir** : le domaine de l'app, en deux ou trois phrases (ce qu'elle fait, pour qui, ce qu'elle ne fait pas).

Symfony 7.4 LTS, PHP 8.5 sur FrankenPHP, outillage qualité (PHPStan max, PHP CS Fixer, Deptrac, PHPUnit, Infection),
OpenAPI généré par NelmioApiDocBundle, CI GitHub Actions. Aucune cible de déploiement : l'image `prod` du `Dockerfile`
est prête à être buildée, chaque app ajoute son déploiement.

## Cadrage

> **À remplir** au bootstrap.

| Question | Réponse |
|---|---|
| Base de données | non / PostgreSQL |
| API HTTP | oui / non |
| Runtime PHP | FrankenPHP (sans worker mode) |
| Déploiement | à définir |

## Prérequis

Docker avec Docker Compose et `make`. PHP et Composer ne sont **pas** nécessaires sur la machine : tout passe par
des conteneurs.

## Créer une app depuis le boilerplate

1. Sur GitHub, bouton **« Use this template »** du dépôt `nicolas-canfrere/symfony-boilerplate`, nom en kebab-case.
2. Cloner le nouveau dépôt, puis nommer l'app, une seule fois :

   ```bash
   make init NAME=<nom-de-l-app>
   ```

   `NAME` est en kebab-case : il sert de nom à l'image de CI et de titre OpenAPI.

   `make init` remplace le nom partout, retire tout ce qui ne sert qu'au boilerplate (dont cette section), puis se
   supprime. Relire `git diff` et commiter. Tant qu'il n'a pas tourné, la CI de pull request échoue.

## Démarrer

1. Lancer l'app et le gate qualité :

   ```bash
   make install   # dépendances PHP (Composer en conteneur)
   make up        # http://localhost:8080
   curl -i http://localhost:8080/ready
   make ci        # tout le gate qualité
   ```

2. Choisir la variante d'architecture et remplacer `deptrac.yaml` : [doc/architecture](doc/architecture/README.md).
3. Ajouter les briques nécessaires (base, Messenger, authentification…) : [doc/modules](doc/modules/README.md).

## Plusieurs piles en parallèle

Le nom du projet compose vient du nom du dossier, et le port hôte est surchargeable : une copie du dépôt dans un
autre dossier a donc sa propre pile.

Cette copie est un **clone local**, jamais un worktree. Dans un worktree, `.git` est un fichier qui pointe vers un
chemin absolu de l'hôte, introuvable dans le conteneur : tout ce qui y appelle git casse, dont
`make mutation MUTATION_DIFF_BASE=…`. Même problème avec `git clone --reference` sans `--dissociate`. Un clone local
utilise des hardlinks : il est rapide et prend peu de place.

```bash
git clone . ../my-app-2 && cd ../my-app-2
git remote set-url origin <url du dépôt GitHub>
make install                 # vendor/ n'est pas copié par le clone
make up HTTP_PORT=8081
```

Pour jeter la pile du clone, `make destroy` : conteneurs, volumes et image construite pour ce projet
(`my-app-2-php`). Un simple `down -v` garde cette image, et ces images s'accumulent d'un clone à l'autre.

```bash
make destroy
cd .. && rm -rf my-app-2
```

## Commandes

`make help` liste tout. Les principales :

| Commande | Rôle |
|---|---|
| `make install` | Installer les dépendances PHP |
| `make up` / `make down` / `make logs` | Démarrer, arrêter, suivre l'app locale |
| `make destroy` | Supprimer la pile : conteneurs, volumes, image construite pour le projet |
| `make console CMD="…"` | Lancer une commande Symfony |
| `make composer-cli` | Shell Composer (`composer require`…) |
| `make test` | Tests PHPUnit |
| `make crap` | Tests avec couverture, échec si une méthode a un CRAP >= 9 ou si une instruction n'est pas couverte |
| `make mutation` | `make crap`, puis mutation testing Infection (MSI 100 %) ; `MUTATION_DIFF_BASE=origin/main` : lignes modifiées seulement |
| `make static-code-analysis` | PHPStan niveau max |
| `make format` / `make check-format` | PHP CS Fixer |
| `make deptrac` | Règles d'architecture |
| `make lint-container` | Lint du container de production |
| `make openapi` / `make openapi-check` / `make openapi-lint` | Générer, vérifier et linter `openapi.yaml` |
| `make ci` | Tout le gate qualité, comme la CI |

## À savoir

- **Runtime FrankenPHP figé** : le `Dockerfile` épingle un tag exact (`1.13.6-php8.5`). Son commentaire d'en-tête
  liste les vérifications à faire après un changement de version. `config.platform.php` de `composer.json` suit la
  version PHP de l'image.
- **Image `dev` à reconstruire** : `make` réutilise l'image locale existante. Après un changement du `Dockerfile`
  (pull compris), lancer `docker compose build php`, sinon les commandes tournent sur l'ancienne image.
- **`config/reference.php`** est généré par Symfony et committé (types des configs PHP, lus par PHPStan). Il peut
  apparaître modifié après une commande `make` locale : c'est du bruit, ne pas le commiter seul.
- **Logs** : configuration Monolog standard (`config/packages/monolog.php`). Les canaux applicatifs sortent en
  direct, le reste est bufferisé et écrit seulement autour d'une erreur. Un environnement ne diffère d'un autre que
  par `LOG_STREAM`, `LOG_LEVEL` et `LOG_LEVEL_FRAMEWORK_ACTION`.
