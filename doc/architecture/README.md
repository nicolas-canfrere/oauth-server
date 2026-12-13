# Architecture : choisir sa variante

Toute app suit l'architecture hexagonale : un **`Core`** (`Domain` + `Application`) isolé du framework et de l'I/O,
des adaptateurs **`Infrastructure`** (pilotés par le Core, ils implémentent ses ports) et **`UserInterface`**
(ils pilotent le Core : HTTP, CLI, consumers). Les dépendances pointent toujours vers le `Core`.

Trois formes existent selon le périmètre métier de l'app. Choisissez-en une au premier code métier, puis remplacez
le `deptrac.yaml` racine par celui de la variante.

| Votre app… | Variante | Arborescence |
|---|---|---|
| couvre **un domaine, sans sous-découpage** | [Un domaine sans BC](single-domain.md) | `src/Core/…`, `src/Infrastructure`, `src/UserInterface` |
| couvre **un domaine découpé en bounded contexts** | [Un domaine, plusieurs BC](bounded-contexts.md) | `src/<BC>/{Core,Infrastructure,UserInterface}` |
| couvre **plusieurs domaines** | [Plusieurs domaines](multi-domain.md) | `src/<Zone>/<BC>/{Core,Infrastructure,UserInterface}` |

En cas de doute, partez de la plus simple : passer d'un domaine sans BC à un domaine découpé revient à déplacer
`Core/`, `Infrastructure/` et `UserInterface/` sous un premier `src/<BC>/`.

## Règles communes

- Le `Core` ne dépend ni d'`Infrastructure` ni d'`UserInterface` : il expose des **ports** (interfaces définies dans
  le `Core`) qu'`Infrastructure` implémente et qu'`UserInterface` invoque.
- `UserInterface` ne touche que le `Core/Application` (commandes, requêtes, DTO de lecture), jamais le `Domain`.
- Un `Domain` n'utilise que `Shared`, PSR et les librairies listées dans la couche `DomainVendor` de Deptrac
  (`symfony/uid` par défaut) : toute autre librairie y entre par décision explicite.
- La couche d'entrée s'appelle **`UserInterface`**, jamais `UI`.
- Le sous-découpage interne d'une couche (CQRS, dossiers `Exception/`, `ValueObject/`…) n'est pas normé ici.

## `src/Shared`

`Shared` est le noyau partagé **technique** : value objects transverses, identifiants utilisés par plusieurs BC,
interfaces de bus. Rien de métier propre à un BC. Ses adaptateurs transverses vivent dans
`Shared/Infrastructure` et `Shared/UserInterface` : c'est là qu'est livrée la sonde `GET /ready`
(`src/Shared/UserInterface/Http/ReadinessController.php`).

## Faire évoluer `deptrac.yaml`

- Ajouter un BC : dupliquer ses cinq couches (`Domain`, `Published`, `Application`, `Infrastructure`,
  `UserInterface`) et ses cinq règles.
- Autoriser un BC à en consulter un autre : ajouter `<AutreBC>.Published` à la règle de **son** `Infrastructure`,
  jamais à son `Core`.
- Autoriser une librairie dans le `Core` : l'ajouter à la couche `DomainVendor` (et la retirer de `Vendor`).
- `make deptrac` tourne avec `--fail-on-uncovered` : toute classe de `src/` doit appartenir à une couche.
