# Variante 1 — Un domaine sans bounded context

## Quand la choisir

L'app porte **un seul domaine métier**, assez petit pour ne pas avoir de frontières internes : un service technique
ou un service métier étroit.

## Arborescence

```text
src/
├── Core/
│   ├── Domain/          # modèle et règles métier, ports
│   └── Application/     # cas d'usage (commandes, requêtes, handlers)
├── Infrastructure/      # adaptateurs pilotés : persistance, clients HTTP, bus…
├── UserInterface/       # adaptateurs pilotants : Http, Cli…
├── Shared/              # noyau technique (+ Shared/Infrastructure, Shared/UserInterface)
└── Kernel.php
```

Namespace : `App\Core\Domain\…`, `App\Infrastructure\…`, `App\UserInterface\…`.

## Règles de dépendance

| Couche | Peut dépendre de |
|---|---|
| `Domain` | `Shared`, PSR, `DomainVendor` |
| `Application` | `Domain`, `Shared`, PSR, `DomainVendor` |
| `Infrastructure` | `Application`, `Domain`, `Shared`, `Shared.Infrastructure`, toute librairie |
| `UserInterface` | `Application`, `Shared`, `Shared.UserInterface`, toute librairie |

## `deptrac.yaml`

```yaml
deptrac:
  paths:
    - src/

  exclude_files:
    - '#^src/Kernel\.php$#'

  layers:
    - name: Domain
      collectors:
        - type: classLike
          value: '^App\\Core\\Domain\\'
    - name: Application
      collectors:
        - type: classLike
          value: '^App\\Core\\Application\\'
    - name: Infrastructure
      collectors:
        - type: classLike
          value: '^App\\Infrastructure\\'
    - name: UserInterface
      collectors:
        - type: classLike
          value: '^App\\UserInterface\\'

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
    Domain: [Shared, Psr, DomainVendor]
    Application: [Domain, Shared, Psr, DomainVendor]
    Infrastructure: [Application, Domain, Shared, Shared.Infrastructure, Psr, DomainVendor, Vendor]
    UserInterface: [Application, Shared, Shared.UserInterface, Psr, DomainVendor, Vendor]
    Shared: [Psr, DomainVendor]
    Shared.Infrastructure: [Shared, Psr, DomainVendor, Vendor]
    Shared.UserInterface: [Shared, Psr, DomainVendor, Vendor]
```
