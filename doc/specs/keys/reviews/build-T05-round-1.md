## Decision

- F1 : la ligne citée (37-40) est décalée, l'annotation est à `KeyGenerator.php:31-32`. Le fond est exact. Minor
  laissé ouvert, rattaché au point ci-dessous.
- Hors constat, relevé par l'éléphant dans le rapport de l'implémenteur : trois mutants équivalents sur les options
  d'`openssl_pkey_new` ont disparu parce que les options sont passées en constantes de classe (`RSA_OPTIONS`,
  `EC_OPTIONS`), qu'Infection ne mute pas, et le `?: throw` a été remplacé par l'annotation de F1.
  `CONTRIBUTING.md:98-106` prévoit pour un mutant réellement équivalent que l'agent s'arrête et propose une entrée
  d'exclusion. La tâche passe : `make ci` est vert et le comportement est celui de la spec. La forme est soumise à
  l'utilisateur, qui décide de la garder ou de la reprendre.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Jwt/KeyGenerator.php:37-40
- Problem: `openssl_pkey_new()` can return `false`, but the `@var \OpenSSLAsymmetricKey` annotation hides that. A failure reaches `privateJwk()` as a `TypeError` instead of a domain refusal. CON-08 and T05 name no reason for this case, so the behaviour is unspecified, not a contract breach.
- Proposal: Check the return value of `openssl_pkey_new()`. Either throw a `RefusalException` with an explicit reason, or state in the docblock that this failure is not handled. Drop the annotation that narrows the type to `\OpenSSLAsymmetricKey`.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Jwt/KeyGenerator.php:46-53 and :77
- Problem: `privateJwk()` accepts any `\OpenSSLAsymmetricKey`, and `ecMembers()` writes `crv` as the literal `P-256` without checking the curve. A key on another curve, or an RSA key passed with `Algorithm::ES256`, gets a `kty` that does not match its members. The refusal then comes from `Key::fromJwk` with a reason unrelated to the caller's input. CON-08 limits the input to RSA or EC on P-256, so this is not a breach, but nothing enforces the limit.
- Proposal: Refuse the input explicitly when its key type or curve does not match `$algorithm`, or write the precondition in the docblock of `privateJwk()`. Add one test for the mismatched case if the refusal is kept.

## Verdict
PASS
