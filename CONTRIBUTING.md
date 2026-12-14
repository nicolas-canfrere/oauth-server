# Contribuer

Comment faire évoluer l'app, pour les humains comme pour les agents de code. Les règles de code non négociables
sont dans [`AGENTS.md`](AGENTS.md), les commandes dans `make help`.

## Ajouter ou modifier une fonctionnalité

Dans cet ordre, même pour un petit changement :

1. **Tests d'abord.** Écrire les tests du comportement attendu via le contrat public (handler, réponse HTTP,
   double de port). `make test` : chaque nouveau test échoue pour la bonne raison (le comportement manque, pas une
   faute de frappe ni une classe absente). Un test vert avant l'implémentation ne prouve rien.
2. **Implémenter** le minimum qui les fait passer.
3. **Du check le moins cher au plus cher** : `make crap`, puis `make mutation MUTATION_DIFF_BASE=origin/main`
   (qui refait le check de `make crap` et réutilise sa couverture).
4. **`make ci` vert** : c'est le gate de la CI de pull request.

## Tests

PHPUnit (`phpunit.dist.xml`) : une dépréciation, une notice ou un warning venu de `src/` fait échouer la suite.
Les tests vivent dans `tests/`, miroir de `src/`, namespace `App\Tests\`.

**Forme**, pour tout test écrit ou touché (un test existant qui ne la suit pas est réécrit) :

- attribut `#[Test]` (jamais de préfixe `test` ni d'annotation `@test`), métadonnées en attributs aussi ;
- nom en snake_case, une phrase qui commence par `it_should_` ;
- trois blocs `// GIVEN`, `// WHEN` (une seule action), `// THEN`, dans cet ordre. Sans mise en place, pas de `GIVEN`.

```php
#[Test]
public function it_should_answer_ok_with_an_empty_body(): void
{
    // GIVEN
    $client = self::createClient();

    // WHEN
    $client->request('GET', '/ready');

    // THEN
    self::assertResponseStatusCodeSame(200);
}
```

**Tester le comportement, pas l'implémentation** : un test survit à un refactoring qui garde le comportement.

- Un cas d'usage se teste par son handler dans `Core/Application`, pas classe par classe. Une classe du `Domain`
  n'a ses propres tests que pour une règle qui mérite d'être épinglée seule (invariant, calcul).
- Un port (interface du `Core`) est remplacé par un double en mémoire écrit à la main dans `tests/TestDoubles/`,
  au namespace du port (`InMemoryOrderRepository`). On vérifie le résultat, l'état du double ou la réponse HTTP.
- Jamais de mock d'une classe de `src/`, jamais d'`expects()` / `with()`. `createStub()` reste permis pour une
  dépendance tierce sans port.
- Un adaptateur `Infrastructure` se teste contre le vrai service (base, broker) en test d'intégration.
- **Contract test** : un double et l'adaptateur réel d'un même port passent la même suite, sinon le double peut
  mentir et laisser un test de handler vert à tort. La suite est une classe abstraite au miroir du port
  (`tests/Ordering/Core/Domain/AbstractOrderRepositoryTestCase.php`, le suffixe `TestCase` évite que PHPUnit
  collecte la suite abstraite comme un test) qui étend `KernelTestCase` et décrit le comportement du port. Elle
  déclare `abstract protected function createRepository()` et, quand le port ne sait pas écrire (finder,
  directory), une méthode `seed…()` abstraite par donnée à préparer. Le test du double
  (`tests/TestDoubles/Ordering/Core/Domain/InMemoryOrderRepositoryTest.php`) et celui de l'adaptateur
  (`DbalOrderRepositoryTest`) en héritent et n'implémentent que ces méthodes. Un cas propre à l'adaptateur
  (contrainte SQL, erreur du driver) reste dans sa classe concrète, jamais dans la suite partagée.
  Exception : un double qui ne fait qu'enregistrer ce qu'il reçoit, sans comportement à imiter (espion
  `Recording…` de `IntegrationEventPublisherInterface`), n'a pas de suite partagée ; son adaptateur réel garde son
  propre test.
- Les logs sont du comportement quand l'app en dépend (audit, monitor, refus de sécurité). On vérifie ce qui est
  stable, jamais le texte du message : niveau et contexte via un `TestHandler` Monolog.

  ```php
  // GIVEN
  $logs = new TestHandler();
  $handler = new PayOrderHandler(new InMemoryOrderRepository(), new Logger('app', [$logs]));

  // WHEN
  $handler(new PayOrderCommand($orderId));

  // THEN
  self::assertTrue($logs->hasRecordThatPasses(
      static fn (LogRecord $record): bool => $orderId === $record->context['orderId'],
      Level::Info,
  ));
  ```

- Données uniques par test (identifiants tirés d'un ULID ou UUID frais) : les tests ne dépendent pas les uns des
  autres et Infection peut les paralléliser.

## Gates qualité

Mesurés sur `src/` seulement. On ne baisse jamais un seuil, on n'exclut jamais de code.

- **Couverture et CRAP** (`make crap`, `bin/crap-check`, `bin/coverage-check`) : 100 % des instructions couvertes,
  aucune méthode à CRAP >= 9. Attrape ce qu'Infection ne voit pas, comme une simple affectation.
- **Mutation** (`make mutation`, `infection.json5`) : MSI et covered MSI à 100 %, un timeout compte comme tué, un
  mutant sauté (« required more time than configured ») fait échouer. Contre un saut : accélérer les tests qui le
  couvrent ou, avec une raison, relever `timeout`. Logs : `var/infection/`.
  - En pull request, seules les lignes modifiées sont mutées (`MUTATION_DIFF_BASE=origin/main`) ; un push sur `main`
    mute tout `src/`, pour attraper un test affaibli sur du code inchangé.
  - La couverture vient de PCOV ; il est coupé pendant les mutants, qui n'en ont pas besoin.
  - Un mutant qui survit se traite dans cet ordre :
    1. Aucun comportement attendu ne demande ce code (une garde « au cas où », un appel sans effet visible, une
       branche que rien n'atteint) : le retirer. L'implémentation devait être le minimum qui fait passer les tests.
    2. Un comportement attendu le demande : il manquait un test à l'étape « Tests d'abord ». L'écrire, et vérifier
       qu'il échoue quand on retire ce code.
    3. Le mutant est **réellement** équivalent (aucun test ne peut le distinguer) : il s'ignore dans
       `infection.json5` pour son seul mutateur, au plus étroit (`ignore` sur la méthode,
       `ignoreSourceCodeByRegex` sur la ligne), avec un commentaire qui dit pourquoi. Un agent de code ne l'ajoute
       pas lui-même : il s'arrête et le propose ([`AGENTS.md`](AGENTS.md)).
- **PHPStan** niveau `max` : types précis, ni `@phpstan-ignore` ni baseline.
- **OpenAPI** (`make openapi-check`, `make openapi-lint`) : un finding Redocly se corrige dans les attributs ; s'il
  ne correspond à rien de réel, il s'ignore dans `.redocly.lint-ignore.yaml` avec un commentaire. Jamais de règle
  désactivée ou rétrogradée.

## Commits

[Conventional Commits](https://www.conventionalcommits.org/), en anglais. Un fichier généré
(`openapi.yaml`) est commité avec le changement qui le régénère.

## Pull requests

Titre : le message du commit principal.

Corps en anglais, comme les commits, avec ces quatre sections dans cet ordre :

```markdown
## Why

## What

## Deployment

## Tests
```

- **Why** : le problème ou le besoin, sans parler du code, avec le lien du ticket s'il y en a un.
- **What** : un point par changement visible de l'extérieur (route, contrat, schéma, configuration). Un fichier
  généré se cite avec la commande qui le régénère. Pas de paraphrase du diff.
- **Deployment** : l'ordre par rapport aux PR d'autres dépôts (avec leur lien), la migration, le secret ou la
  variable à créer avant, ce qu'il faut vérifier après. `Nothing to do.` s'il n'y a rien.
- **Tests** : les commandes lancées et leur résultat, ce qui a été vérifié à la main, ce qui n'a pas pu l'être et
  pourquoi.
