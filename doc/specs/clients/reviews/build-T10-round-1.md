## Decision
- F1 : écarté. Le fait est exact, mais T10 exclut cette garde et dit ce qui tient le CON-08 : le handler et la contrainte du CON-05. Le choix et sa raison sont maintenant dans DEC-25, à confirmer par Nicolas. Sans ce constat, aucun Blocker ni Major : le verdict devient PASS.
- F2 : écarté, le dépôt a d'autres signatures longues sur une ligne (`VerifyJwtConsoleCommand::keySetQuery`, `ServerKey::announce`).

## Findings
### F1
- Severity: Major
- Location: src/Core/Domain/Clients/Client.php:21-30
- Problem: `Client::register` now takes the method and the hash as two independent arguments, and checks neither against the other. It accepts `ClientSecret` with a `null` hash, or `None` with a hash. CON-08 (doc/specs/clients/spec.md:650) says `secretHash` is `null` if and only if the method is `None`, and T10 cites CON-08. The plan's reason for dropping the guard is that the handler and CON-05 keep the pair consistent, but that holds only for the handler path. No test in the diff or in the cited tests passes a mismatched pair to `Client::register`, so the rule the domain object is meant to carry is now untested.
- Proposal: Keep the T10 signature, and make `register` refuse a mismatched pair (`ClientSecret` without a hash, or `None` with one), with a test that calls `Client::register` directly. If the plan forbids that guard, the plan must say in T10 how CON-08 is still met. Otherwise the spec must be changed first.

### F2
- Severity: Minor
- Location: src/Core/Domain/Clients/Client.php:21
- Problem: The new `register` signature is one line of about 150 characters. The other signatures of the feature are split one parameter per line, for example the constructor at src/Core/Domain/Clients/Client.php:12-19 and the handler constructor at src/Core/Application/Clients/RegisterClientHandler.php:18-22.
- Proposal: Split the parameter list over several lines, as the constructor above it does.

## Verdict
FAIL
