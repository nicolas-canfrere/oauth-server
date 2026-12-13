# Variante 2 — Un domaine, plusieurs bounded contexts

## Quand la choisir

L'app porte **un domaine métier** découpé en **bounded contexts** : des périmètres au langage propre, candidats à
une extraction future (par exemple `Catalog` et `Sales`).

## Arborescence

```text
src/
├── Catalog/                 # un BC
│   ├── Core/
│   │   ├── Domain/
│   │   └── Application/
│   │       └── Published/   # contrat public du BC
│   ├── Infrastructure/
│   └── UserInterface/
├── Sales/                   # un autre BC, même structure
├── Shared/                  # noyau technique (+ Shared/Infrastructure, Shared/UserInterface)
└── Kernel.php
```

Namespace : `App\<BC>\Core\Domain\…`.

## Règles de dépendance

Dans un BC, les règles de la [variante 1](single-domain.md). Entre BC :

- un BC n'atteint un autre BC **que via le `Core/Application/Published` de celui-ci**, et **seulement depuis son
  `Infrastructure`** (un adaptateur qui implémente un port de son propre `Core`) ;
- jamais de dépendance entre deux `Domain`, ni d'un `Core` vers un autre BC.

## Le contrat publié : `Published/`

Chaque BC expose un **Open Host Service** : son `Core/Application`, le même point d'entrée pour sa `UserInterface`
et pour les autres BC. Ce qui franchit la frontière est son **Published Language**, rangé dans
`Core/Application/Published/` :

```text
src/Catalog/Core/Application/
├── Published/                     # contrat public du BC
│   ├── Query/GetProductQuery.php
│   ├── Command/RepriceProduct.php
│   ├── View/ProductView.php
│   └── Event/ProductRepriced.php
├── Query/GetProductHandler.php    # interne
└── Command/RepriceProductHandler.php
```

- `Published` ne contient que des messages et des DTO : jamais de handler ni de logique.
- `Published` n'importe rien du `Domain` de son BC : une View expose des scalaires ou des value objects de
  `Shared`, sinon le `Domain` fuit à travers le contrat.
- Le reste d'`Application` est privé : un handler ou un DTO interne change sans que les autres BC le voient.
- Modifier un type de `Published` casse un contrat : ajoutez une V2 plutôt que de changer la V1 en place.
- Le BC consommateur ne se conforme pas au modèle du producteur : son `Core` exprime le besoin par un port, dans sa
  propre langue, et l'adaptateur de son `Infrastructure` (l'ACL) traduit le contrat publié.

Si un BC est extrait en service, `Published/` devient la source du schéma de son API et de ses messages (OpenAPI,
schémas versionnés, vérifiés en CI). Ne partagez pas ses classes dans un package Composer commun : chaque service
garde ses propres DTO, le contrat partagé est le schéma.

## `deptrac.yaml`

Exemple avec deux BC, `Catalog` et `Sales`, où `Sales` consulte `Catalog`. Renommez-les et dupliquez un bloc par BC.
La couche `<BC>.Application` exclut `Published` : aucune classe n'appartient à deux couches.

```yaml
deptrac:
  paths:
    - src/

  exclude_files:
    - '#^src/Kernel\.php$#'

  layers:
    - name: Catalog.Domain
      collectors:
        - type: classLike
          value: '^App\\Catalog\\Core\\Domain\\'
    - name: Catalog.Application
      collectors:
        - type: classLike
          value: '^App\\Catalog\\Core\\Application\\(?!Published\\)'
    - name: Catalog.Published
      collectors:
        - type: classLike
          value: '^App\\Catalog\\Core\\Application\\Published\\'
    - name: Catalog.Infrastructure
      collectors:
        - type: classLike
          value: '^App\\Catalog\\Infrastructure\\'
    - name: Catalog.UserInterface
      collectors:
        - type: classLike
          value: '^App\\Catalog\\UserInterface\\'

    - name: Sales.Domain
      collectors:
        - type: classLike
          value: '^App\\Sales\\Core\\Domain\\'
    - name: Sales.Application
      collectors:
        - type: classLike
          value: '^App\\Sales\\Core\\Application\\(?!Published\\)'
    - name: Sales.Published
      collectors:
        - type: classLike
          value: '^App\\Sales\\Core\\Application\\Published\\'
    - name: Sales.Infrastructure
      collectors:
        - type: classLike
          value: '^App\\Sales\\Infrastructure\\'
    - name: Sales.UserInterface
      collectors:
        - type: classLike
          value: '^App\\Sales\\UserInterface\\'

    # Shared kernel and its two adapter sides.
    - name: Shared
      collectors:
        - type: classLike
          value: '^App\\Shared\\(?!Infrastructure\\|UserInterface\\)'
    - name: Shared.Infrastructure
      collectors:
        - type: classLike
          value: '^App\\Shared\\Infrastructure\\'
    - name: Shared.UserInterface
      collectors:
        - type: classLike
          value: '^App\\Shared\\UserInterface\\'

    # Vendors. `DomainVendor` lists the few libraries a Core may use: extend it on purpose.
    - name: Psr
      collectors:
        - type: classLike
          value: '^Psr\\'
    - name: DomainVendor
      collectors:
        - type: classLike
          value: '^Symfony\\Component\\Uid\\'
    - name: Vendor
      collectors:
        - type: bool
          must:
            - type: classLike
              value: '^(?!App\\)[^\\]+\\'
          must_not:
            - type: classLike
              value: '^Psr\\'
            - type: classLike
              value: '^Symfony\\Component\\Uid\\'

  ruleset:
    Catalog.Domain: [Shared, Psr, DomainVendor]
    Catalog.Published: [Shared, Psr, DomainVendor]
    Catalog.Application: [Catalog.Domain, Catalog.Published, Shared, Psr, DomainVendor]
    Catalog.Infrastructure: [Catalog.Application, Catalog.Published, Catalog.Domain, Shared, Shared.Infrastructure, Psr, DomainVendor, Vendor]
    Catalog.UserInterface: [Catalog.Application, Catalog.Published, Shared, Shared.UserInterface, Psr, DomainVendor, Vendor]
    # Sales reaches Catalog only through Catalog's Core/Application/Published, from its own Infrastructure.
    Sales.Domain: [Shared, Psr, DomainVendor]
    Sales.Published: [Shared, Psr, DomainVendor]
    Sales.Application: [Sales.Domain, Sales.Published, Shared, Psr, DomainVendor]
    Sales.Infrastructure: [Sales.Application, Sales.Published, Sales.Domain, Shared, Shared.Infrastructure, Psr, DomainVendor, Vendor, Catalog.Published]
    Sales.UserInterface: [Sales.Application, Sales.Published, Shared, Shared.UserInterface, Psr, DomainVendor, Vendor]
    Shared: [Psr, DomainVendor]
    Shared.Infrastructure: [Shared, Psr, DomainVendor, Vendor]
    Shared.UserInterface: [Shared, Psr, DomainVendor, Vendor]
```
