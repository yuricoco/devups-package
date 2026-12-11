# Contribuer à Devups

Merci de l'intérêt porté à ce framework. Ce document explique comment ce
dépôt est organisé et comment y proposer une contribution, dans le même
esprit que les chantiers déjà menés (voir `TODO.md`).

## Avant de commencer

1. Lire le [`README.md`](README.md) : organisation des dossiers (`dclass/`
   le cœur, `src/` les modules livrés, `route/` les routes, `config/` la
   configuration), prérequis (PHP ≥ 8.3, MySQL/MariaDB, Composer).
2. Lire `TODO.md` : historique complet des chantiers passés (v7.1, v8.0,
   v8.1, v8.2...), avec pour chacun le diagnostic, les décisions prises et
   pourquoi, et les limites documentées plutôt que cachées. C'est la
   meilleure source pour comprendre *pourquoi* le code est écrit ainsi à un
   endroit donné avant de le changer.
3. Pour un changement non trivial (nouvelle fonctionnalité, changement de
   comportement de l'ORM ou du routeur), ouvrir une issue de discussion
   avant la pull request - certains choix (ex. niveau PHPStan plafonné à 5,
   `with()` non batché par défaut) sont des décisions documentées, pas des
   oublis.

## Mettre en place l'environnement

```bash
git clone https://github.com/yuricoco/devups-package.git
cd devups-package
composer install                 # installe aussi PHPUnit (require-dev)
cp config/constante.example.php config/constante.php
cp .env.example .env
```

Aucune base réelle n'est nécessaire pour contribuer au cœur : la suite de
tests crée et détruit sa propre base dédiée (`DB_NAME=devups_phpunit` par
défaut, voir `phpunit.xml.dist`) à chaque exécution. Ne jamais faire pointer
`DB_NAME` vers une base contenant de vraies données.

## Lancer les tests

```bash
composer test               # toutes les suites (Unit + Integration + E2E)
composer test:unit          # sans base de données
composer test:integration   # base de test recréée à chaque exécution
composer test:e2e           # serveur HTTP local démarré automatiquement
composer phpstan            # analyse statique (niveau voir phpstan.neon.dist)
```

`composer test` doit rester vert avant et après chaque commit - c'est la
règle appliquée à tous les chantiers passés de ce dépôt. La CI
(`.github/workflows/tests.yml`) relance la même chose sur PHP 8.3/8.4/8.5 à
chaque push/PR ; un run rouge doit être traité comme un vrai défaut avant
toute autre chose (voir `TODO.md`, section "CI cassée... corrigée
2026-12-11" pour un exemple de diagnostic complet d'une CI rouge).

## Convention des commits et pull requests

- Un commit par sous-étape logique, message au format
  `type(portée): description` (`fix`, `feat`, `test`, `docs`, `refactor`...),
  en français, comme l'historique git existant.
- Toute correction dans `dclass/` (le cœur) est accompagnée d'un test qui
  **échoue avant** et **passe après** le correctif - jamais de correction
  "à l'œil" sans test de régression. Les tests d'intégration vivent dans
  `tests/Integration/`.
- Les migrations de schéma vivent dans `database/migration/` et s'appliquent
  uniquement via `php devups migrate` sur la base de test, jamais en
  modifiant une table à la main.
- Jamais de secret (clé API, mot de passe, token) commité - `config/*.php`
  généré depuis `*.example.php` et `.env` sont gitignorés pour cette raison.
- Les pull requests partent de `master` (ou de la branche de release en
  cours si indiqué par le mainteneur) et sont revues avant fusion - aucun
  push direct sur `master`.

## Signaler un bug de sécurité

Ne pas ouvrir d'issue publique - voir [`SECURITY.md`](SECURITY.md).

## Zones du code et qui les connaît

| Zone | Fichiers clés |
|---|---|
| ORM maison (Tchutte) | `dclass/devups/Tchutte/DBAL.php`, `QueryBuilder.php` |
| Modèles / hydratation | `dclass/devups/model/Model.php`, `ModelTrait.php` |
| Routeur / HTTP | `dclass/devups/Request.php`, `dclass/devups/Router.php` |
| Authentification | `dclass/devups/Auth.php` |
| Générateur de code | `dclass/generator/` |
| Migrations | `dclass/devups/Migration/`, `database/migration/` |

Pour le contexte historique de chacune (bugs déjà corrigés, limites connues,
décisions de conception), chercher le nom du fichier dans `TODO.md` avant de
modifier - la plupart des choix non évidents y sont expliqués.
