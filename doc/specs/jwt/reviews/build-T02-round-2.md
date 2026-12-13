# Build T02 — round 2 (vérification de l'éléphant)

Verdict: FAIL

La correction ne suit pas la tâche T02 telle que le plan l'écrit après le round 1.

| Attendu par T02 | Constaté |
|---|---|
| `Json::object(string $json): ?\stdClass`, et `Jwk::fromJson` qui lit `get_object_vars` de cet objet | Absent : `grep -rn 'get_object_vars\|function object' src/Core/Domain/Jwt/` ne rend rien |
| Test `key_ops` = `{"0":"sign"}` → `malformed_key`, `#[Group('INV-11')]` | Absent de `tests/Core/Domain/Jwt/KeyTest.php` (seule la ligne `{"a":"sign"}` existe, ligne 169) |
| Tests de `Json::object` dans `JsonTest` | Absents |

Sortie de la commande de contrôle, dans le conteneur `php` :

```text
$ php -r '… Key::fromJwk("{\"kty\":\"oct\",\"k\":\"…\",\"key_ops\":{\"0\":\"sign\"}}","HS256"); var_dump($k->canSign());'
bool(true)
```

Une JWK dont `key_ops` est l'objet JSON `{"0":"sign"}` est donc acceptée et peut signer, contre INV-11
(`spec.md:89`). `Key.php:71` utilise `array_is_list` sur le mode tableau de `json_decode`, où cet objet devient
une liste.

Cause : le rapport du round 1, donné à l'implémenteur comme « Review to fix first », propose `array_is_list`,
alors que le plan corrigé dit que cela ne suffit pas. L'implémenteur a suivi le rapport.

Les checks de « Commands » n'ont pas été relancés pour ce round.
