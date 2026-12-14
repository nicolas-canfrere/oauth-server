## Decision

- Ce rapport vient de la vérification de l'éléphant, pas d'un relecteur : `make ci` échoue sur un mutant survivant.
- Le mutant se traite dans l'ordre de `CONTRIBUTING.md:98-106`, sans entrée d'exclusion. Regarder comment
  `App\Core\Application\Jwt\JwtRefusedException` et ses tests traitent le message, et s'y aligner.
- Lancer `make ci` sans `MUTATION_DIFF_BASE`, comme la règle commune du plan le dit maintenant : avec une base de
  diff, Infection ne mute pas un fichier non suivi par git.
- Ne changer rien d'autre que ce que ce mutant demande.

## Findings
### F1
- Severity: Major
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Application/Keys/KeyRefusedException.php:17
- Problem: `make ci` fails. Infection reports one escaped mutant, so the MSI is below 100 %.

```text
489 tests, 1194 assertions: OK
     597 mutants were killed by Test Framework
       1 covered mutants were not detected
 [ERROR] The minimum required MSI percentage should be 100%, but actual is
make: *** [Makefile:138: mutation] Error 1

Escaped mutants:
1) /app/src/Core/Application/Keys/KeyRefusedException.php:17    [M] MethodCallRemoval

         public readonly string $reason,
         string $message,
     ) {
-        parent::__construct($message);
+
     }
```

## Verdict
FAIL
