## Decision
Nouvelle relecture du diff de la tâche tel que commité : celui du round 1 était tronqué.
- F1 : écarté, les scénarios SC-13 et SC-15 sont des séquences.
- F2 : déjà corrigé, les commentaires ont été retirés.
- F3 : laissé ouvert pour l'aide des tests ; écarté pour les commandes, dont la partie commune est dans `ConsoleProtocol`.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/clients-T08-full.diff:311-320 (ClientConsoleCommandsTest, first test) and :494-503 (ClientSecretsTest)
- Problem: The `// WHEN` block holds 8 and 9 `runCommand` actions. The plan's test convention says `// WHEN` is a single action (plan line 62). T05 shows the expected pattern for a multi-step scenario: the setup goes in `// GIVEN` and only the last action is `// WHEN`.
- Proposal: Keep one action in `// WHEN` in each test. Move the earlier commands to `// GIVEN`, or split the scenario so that each test has one action. The assertions stay the same.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/clients-T08-full.diff:290, :436-438, :534, :557, :575-577
- Problem: The added test files carry prose comments and docblocks: "Stand, in the input of a data provider…", "The client_id that `app:clients:register` wrote…", "The output that creates a secret holds it…", "Two registrations, one change of secret…", "The value that a command wrote…". AGENTS.md:57-64 allows only `// GIVEN`, `// WHEN`, `// THEN`, PHPDoc types and the other listed cases. The Definition of Done grep (plan line 172) covers only `src` and `migrations`, so it misses these lines.
- Proposal: Delete the prose comments and docblocks. Keep the `@param` and `@return` PHPDoc types, which PHPStan reads. Rely on names such as `clientIdOf` and `valueOf` for intent.

### F3
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/clients-T08-full.diff:420-434 and :565-573 (`register`/`runCommand` helpers, duplicated in both test files); :38-44, :92-98, :145-151 (the `client_id` guard and the `try`/`catch` repeated in three commands)
- Problem: The `runCommand` helper is written identically in two test files, and `clientIdOf`/`valueOf` do the same extraction job. In the commands, the `filledArgument` guard, the `refuseUsage` message `'The command needs the client_id of the client.'` and the `try`/`catch` → `ConsoleProtocol::refuse` block appear three times. The plan's refactor step (plan line 22) asks to remove duplication in the listed files.
- Proposal: Factor the test helper into one place, such as a shared trait under `tests/UserInterface/Cli/`, or accept the duplication and say so. For the commands, it is acceptable to keep three small classes as they are, because AGENTS.md forbids premature abstraction. At minimum, pull the repeated refusal message into one constant or keep it as is, and do not add a base class.

## Verdict
PASS
