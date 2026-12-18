# oauth-server

Serveur d'autorisation OAuth 2.1 et OpenID Connect, écrit sans bibliothèque OAuth2 ni JWT pour apprendre les
standards. Il suit le brouillon OAuth 2.1 et les RFC qui le complètent. C'est un projet d'apprentissage : il n'est
pas prévu pour protéger de vraies applications.

Symfony 7.4 LTS, PHP 8.5 sur FrankenPHP, outillage qualité (PHPStan max, PHP CS Fixer, Deptrac, PHPUnit, Infection),
OpenAPI généré par NelmioApiDocBundle, CI GitHub Actions. Aucune cible de déploiement : l'image `prod` du `Dockerfile`
est prête à être buildée, chaque app ajoute son déploiement.

## Cadrage

| Question | Réponse |
|---|---|
| Architecture | Un domaine, sans bounded context ([variante 1](doc/architecture/single-domain.md)) |
| Base de données | PostgreSQL, ajoutée par la première étape qui enregistre des données |
| API HTTP | oui |
| Runtime PHP | FrankenPHP (sans worker mode) |
| Déploiement | aucun |

## Prérequis

Docker avec Docker Compose et `make`. PHP et Composer ne sont **pas** nécessaires sur la machine : tout passe par
des conteneurs.

## Démarrer

1. Lancer l'app et le gate qualité :

   ```bash
   make install   # dépendances PHP (Composer en conteneur)
   make up        # http://localhost:8080
   curl -i http://localhost:8080/ready
   make ci        # tout le gate qualité
   ```

2. Ajouter les briques nécessaires (base, Messenger, authentification…) : [doc/modules](doc/modules/README.md).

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
| `make composer-audit` | Échec si un paquet de `composer.lock` a une faille connue ou est abandonné |
| `make ci` | Tout le gate qualité, comme la CI |

## Valeurs émises par le serveur

Le serveur tire lui-même ces valeurs, à l'enregistrement d'un client (`app:clients:register`) et au changement d'un
secret (`app:clients:change-secret`).

| Valeur | Longueur | Alphabet |
|---|---|---|
| `client_id` | 22 caractères | `A-Z`, `a-z`, `0-9`, `-`, `_` (base64url, RFC 4648 §5, sans remplissage) |
| `client_secret` | 43 caractères | le même |

Ces longueurs peuvent grandir, un client ne doit donc pas les supposer fixes (brouillon OAuth 2.1, §1.7.1 :
« Implementations MUST NOT assume that a value they receive fits within a particular length »).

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
