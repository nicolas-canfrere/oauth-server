# API HTTP avec payloads

NelmioApiDocBundle est déjà installé : `openapi.yaml` est généré depuis les attributs `OA\` (`make openapi`),
vérifié en CI (`make openapi-check`) et linté (`make openapi-lint`). La documentation n'est **jamais exposée en
ligne** : aucune route Nelmio, pas de Swagger UI.

## Ajouter des payloads

- `composer require symfony/serializer symfony/validator`.
- Corps de requête : DTO dans `UserInterface/Http`, `#[MapRequestPayload]` dans le contrôleur, contraintes
  `Assert\…` sur le DTO, schéma décrit par un `OA\Schema` sur le DTO (pas inline dans le contrôleur).
- Erreurs : Problem Details RFC 9457 (`application/problem+json`, membres `type`, `title`, `status`, `detail`,
  `instance`), schémas partagés déclarés dans `config/packages/nelmio_api_doc.php`.
- Chaque modification d'API régénère `openapi.yaml` dans le même commit. Un problème Redocly se corrige dans les
  attributs ; s'il ne correspond à rien de réel, il s'ignore dans `.redocly.lint-ignore.yaml` avec un commentaire,
  jamais en désactivant la règle.

## Idempotence

Un client qui n'a pas eu de réponse (timeout, coupure) réessaie. GET, PUT et DELETE sont idempotents par définition
(RFC 9110 §9.2.2) ; un POST rejoué crée un doublon. Par ordre de préférence :

1. **Idempotent par conception.** Le client génère l'identifiant (ULID) et crée la ressource par
   `PUT /resources/{id}` : rejouer retombe sur la même ressource. Ni table ni middleware.
2. **Idempotent par contrainte métier.** Une contrainte d'unicité sur la clé naturelle (une réservation par demande
   et par agence) fait d'un doublon un conflit détecté par la base, rendu en `409`.
3. **`Idempotency-Key` sur un POST** qui ne peut pas devenir un PUT (modèle Stripe, brouillon IETF
   `draft-ietf-httpapi-idempotency-key-header`).

### `Idempotency-Key`

Un `IdempotencyMiddleware` du bus de commandes et une table `processed_commands`.

- Le contrôleur lit l'en-tête et le passe à la commande ; la commande expose sa clé et un `type()` versionné
  (`<context>.<action>.v1`, jamais le FQCN : renommer la classe orphelinerait les lignes). Le couple
  `(type, idempotency_key)` est le scope : une clé n'est unique que pour une opération.
- Un middleware du bus de commandes, placé **dans** la transaction du handler, réclame le couple par
  `INSERT … ON CONFLICT DO NOTHING`. Zéro ligne insérée : déjà traité, le handler n'est pas appelé. Un rollback du
  handler annule aussi la réclamation, donc un échec reste rejouable. Deux requêtes concurrentes se départagent par
  l'index unique : la seconde attend le commit de la première, puis voit le conflit. Jamais de « SELECT puis
  INSERT ».
- La table garde aussi une empreinte de la requête (hash du corps normalisé). Même clé, corps différent : `422`.
- **Même réponse au rejeu.** Le client qui réessaie doit recevoir le même `201` et la même `Location` que le premier
  appel. Le middleware ne stocke pas de réponse : le contrôleur la reconstruit en relisant la ressource
  (identifiant dérivé de la commande), que le handler ait tourné ou non.
- Clé absente sur une route qui l'exige : `400`. Toutes ces erreurs sont des Problem Details.
- Déclarer l'en-tête dans les attributs : `OA\Parameter(name: 'Idempotency-Key', in: 'header', required: true)`,
  puis `make openapi`.
- La table suit les règles de [postgresql.md](postgresql.md) (migration à la main, descriptions obligatoires) et prévoit
  sa purge dès sa création : une clé n'a pas à vivre plus longtemps que la fenêtre de retry des clients.
