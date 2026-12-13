# Logs

## Configuration

`config/packages/monolog.php` suit un standard : les canaux que l'app écrit elle-même sont listés dans
`$applicative` et sortent en direct ; le reste est bufferisé en production et écrit seulement autour d'une erreur.
Un signal qui doit toujours sortir (monitor, refus de sécurité) va donc dans un canal applicatif. Deux
environnements ne diffèrent que par `LOG_STREAM`, `LOG_LEVEL` et `LOG_LEVEL_FRAMEWORK_ACTION`.

## Choisir le niveau

Règle d'or : « Voudrais-tu être réveillé pour ce log ? »

| Réponse | Niveau | Exemples |
|---|---|---|
| non | `info` | comportement normal : début/fin d'un traitement, utilisateur connecté |
| non | `notice` | événement notable mais normal : demande validée, réponse partenaire reçue |
| peut-être demain | `warning` | comportement inattendu à analyser : donnée manquante, latence anormale |
| peut-être demain | `error` | erreur bloquante dans un flux, sans panne globale : exception non gérée, appel API échoué |
| oui, maintenant | `critical` | composant indisponible, exception inattendue |
| oui, maintenant | `alert` / `emergency` | système inutilisable |

`debug` sert seulement aux détails d'exécution en local. Dans le doute, prendre le niveau au-dessus.

Un événement normal n'est jamais un `error` (token expiré, payload refusé par la validation, ressource absente) : en
production, il viderait le buffer de 50 lignes du framework.

## Écrire le log

- Les valeurs vont dans le contexte, pas dans le message : `$logger->info('Order {orderId} paid', ['orderId' => $id])`.
  Le message reste stable (`process_psr_3_messages` est coupé en production) et le contexte est indexé.
- Un log décrit le contexte et la cause d'**un** événement : jamais un log pour compter.
- Tester un log dont l'app dépend : [CONTRIBUTING › Tests](../CONTRIBUTING.md#tests).
