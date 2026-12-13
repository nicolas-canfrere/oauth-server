# Authentification

- `composer require symfony/security-bundle` ; `config/packages/security.php` (convertir la recette).
- Firewall stateless pour l'API, authenticator selon le fournisseur de jetons.
- La sonde `/ready` reste publique : `access_control` `['path' => '^/ready$', 'roles' => 'PUBLIC_ACCESS']`, ou
  aucune règle globale et des `#[IsGranted]` par route.
- OpenAPI : déclarer le `securitySchemes` dans `config/packages/nelmio_api_doc.php` et garder `security: []` sur les
  routes publiques.
- Les refus d'authentification que l'on veut voir à coup sûr en production s'écrivent sur un **canal applicatif**
  (voir `config/packages/monolog.php`) : le canal `security` est bufferisé par le standard Monolog.
