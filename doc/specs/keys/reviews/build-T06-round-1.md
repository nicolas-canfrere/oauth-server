## Decision

- Ce rapport vient de la vérification de l'éléphant, pas d'un relecteur : `make ci` échoue sur un mutant survivant.
- Le mutant se traite dans l'ordre de `CONTRIBUTING.md:98-106`, sans entrée d'exclusion. Regarder comment
  `VerifyJwtQuery` et son test traitent la même valeur par défaut, et s'y aligner.
- Lancer `make ci` sans `MUTATION_DIFF_BASE` : avec `MUTATION_DIFF_BASE=origin/main`, Infection ne mute pas un
  fichier non suivi par git, et `VerifyJwtWithKeySetQuery.php` l'est tant que la tâche n'est pas commitée.
- Ne changer rien d'autre que ce que ce mutant demande.

## Findings
### F1
- Severity: Major
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Application/Jwt/VerifyJwtWithKeySetQuery.php:15
- Problem: `make ci` fails. Infection reports one escaped mutant, so the MSI is below 100 %.

```text
447 tests, 1073 assertions: OK
     547 mutants were killed by Test Framework
       1 covered mutants were not detected
 [ERROR] The minimum required MSI percentage should be 100%, but actual is
make: *** [Makefile:138: mutation] Error 1

Escaped mutants:
1) /app/src/Core/Application/Jwt/VerifyJwtWithKeySetQuery.php:15    [M] TrueValue

         public ?string $audience,
-        public bool $expirationRequired = true,
+        public bool $expirationRequired = false,
         public int $leeway = VerifyJwtQuery::DEFAULT_LEEWAY,
```

## Verdict
FAIL
