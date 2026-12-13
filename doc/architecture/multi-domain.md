# Variante 3 — Plusieurs domaines

## Quand la choisir

L'app couvre **plusieurs domaines métier**, chacun découpé en bounded contexts.

## Arborescence

```text
src/
├── Catalog/                         # zone (domaine)
│   ├── Pricing/                     # BC sous sa zone
│   │   ├── Core/
│   │   │   ├── Domain/
│   │   │   └── Application/
│   │   │       └── Published/       # contrat public du BC
│   │   ├── Infrastructure/
│   │   └── UserInterface/
│   └── Inventory/
├── Sales/                           # autre zone
│   └── Ordering/
├── Shared/                          # noyau technique (+ Shared/Infrastructure, Shared/UserInterface)
└── Kernel.php
```

- Le premier niveau de `src/` ne contient **que des zones et `Shared`** : jamais un BC posé directement sous `src/`.
- La zone est un segment de namespace : `App\<Zone>\<BC>\Core\Domain\…`.
- Une **ACL entrante** (traduction d'un événement d'un BC voisin en commande de son propre BC) se place sous la zone
  de son BC **consommateur**, jamais sous celle du producteur.

## Règles de dépendance

Dans un BC, les règles de la [variante 1](single-domain.md) ; entre BC, celles de la
[variante 2](bounded-contexts.md), que les deux BC soient dans la même zone ou non.

## `deptrac.yaml`

Exemple avec `Catalog\Pricing` et `Sales\Ordering`, le second consultant
le premier. Renommez-les et dupliquez un bloc par BC.

```yaml
deptrac:
  paths:
    - src/

  exclude_files:
    - '#^src/Kernel\.php$#'

  layers:
    - name: Catalog.Pricing.Domain
      collectors:
        - type: classLike
          value: '^App\\Catalog\\Pricing\\Core\\Domain\\'
    - name: Catalog.Pricing.Application
      collectors:
        - type: classLike
          value: '^App\\Catalog\\Pricing\\Core\\Application\\(?!Published\\)'
    - name: Catalog.Pricing.Published
      collectors:
        - type: classLike
          value: '^App\\Catalog\\Pricing\\Core\\Application\\Published\\'
    - name: Catalog.Pricing.Infrastructure
      collectors:
        - type: classLike
          value: '^App\\Catalog\\Pricing\\Infrastructure\\'
    - name: Catalog.Pricing.UserInterface
      collectors:
        - type: classLike
          value: '^App\\Catalog\\Pricing\\UserInterface\\'

    - name: Sales.Ordering.Domain
      collectors:
        - type: classLike
          value: '^App\\Sales\\Ordering\\Core\\Domain\\'
    - name: Sales.Ordering.Application
      collectors:
        - type: classLike
          value: '^App\\Sales\\Ordering\\Core\\Application\\(?!Published\\)'
    - name: Sales.Ordering.Published
      collectors:
        - type: classLike
          value: '^App\\Sales\\Ordering\\Core\\Application\\Published\\'
    - name: Sales.Ordering.Infrastructure
      collectors:
        - type: classLike
          value: '^App\\Sales\\Ordering\\Infrastructure\\'
    - name: Sales.Ordering.UserInterface
      collectors:
        - type: classLike
          value: '^App\\Sales\\Ordering\\UserInterface\\'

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
    Catalog.Pricing.Domain: [Shared, Psr, DomainVendor]
    Catalog.Pricing.Published: [Shared, Psr, DomainVendor]
    Catalog.Pricing.Application: [Catalog.Pricing.Domain, Catalog.Pricing.Published, Shared, Psr, DomainVendor]
    Catalog.Pricing.Infrastructure: [Catalog.Pricing.Application, Catalog.Pricing.Published, Catalog.Pricing.Domain, Shared, Shared.Infrastructure, Psr, DomainVendor, Vendor]
    Catalog.Pricing.UserInterface: [Catalog.Pricing.Application, Catalog.Pricing.Published, Shared, Shared.UserInterface, Psr, DomainVendor, Vendor]
    # A BC of another zone is reached the same way: its Core/Application/Published, from Infrastructure.
    Sales.Ordering.Domain: [Shared, Psr, DomainVendor]
    Sales.Ordering.Published: [Shared, Psr, DomainVendor]
    Sales.Ordering.Application: [Sales.Ordering.Domain, Sales.Ordering.Published, Shared, Psr, DomainVendor]
    Sales.Ordering.Infrastructure: [Sales.Ordering.Application, Sales.Ordering.Published, Sales.Ordering.Domain, Shared, Shared.Infrastructure, Psr, DomainVendor, Vendor, Catalog.Pricing.Published]
    Sales.Ordering.UserInterface: [Sales.Ordering.Application, Sales.Ordering.Published, Shared, Shared.UserInterface, Psr, DomainVendor, Vendor]
    Shared: [Psr, DomainVendor]
    Shared.Infrastructure: [Shared, Psr, DomainVendor, Vendor]
    Shared.UserInterface: [Shared, Psr, DomainVendor, Vendor]
```
