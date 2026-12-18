# Politique de sécurité

## Versions supportées

Devups suit [SemVer](https://semver.org/). Seule la dernière version mineure
publiée sur [Packagist](https://packagist.org/packages/spacekola/devups) reçoit
des correctifs de sécurité.

| Version        | Supportée |
|-----------------|-----------|
| 8.0.x (actuelle) | ✅ |
| 7.1.x            | ❌ (voir [`UPGRADE-8.0.md`](UPGRADE-8.0.md) pour migrer) |
| < 7.1            | ❌ |

## Signaler une vulnérabilité

**Ne pas ouvrir d'issue ou de pull request publique** pour une vulnérabilité :
cela expose les utilisateurs non encore patchés.

Envoyer un e-mail à **aurelienatemkeng@spacekola.com** avec :

- une description du problème et de son impact (quelle entité, quel
  contrôle contourné, quelles données exposées) ;
- les étapes de reproduction, ou un patch de test (`tests/Integration/`,
  voir [`README.md`](README.md#tests)) qui échoue sans le correctif ;
- la version de Devups concernée (`composer.json` / tag git).

Accusé de réception visé sous 72h. Un correctif confirmé est traité comme les
chantiers de sécurité déjà menés sur ce dépôt (voir `TODO.md`, ÉTAPE B
"Sécurité du QueryBuilder", ÉTAPE K "Mots de passe", ÉTAPE H "Audit
require/include/file_get_contents") : diagnostic écrit, test qui échoue avant
et passe après, puis release dédiée. Le crédit du rapport (nom ou pseudonyme)
est mentionné dans `CHANGELOG.md` sauf demande contraire.

## Périmètre

Sont dans le périmètre : le cœur du framework (`dclass/`), les modules
fournis (`src/devupscms`, `src/devupsfront`, `src/devups`), le routeur et les
middlewares HTTP, l'authentification (`Auth`, JWT, "remember me"), l'ORM
maison Tchutte et le générateur de code.

Sont hors périmètre : une application construite **avec** Devups (signaler au
mainteneur de cette application), les dépendances tierces listées dans
`composer.json` (signaler en amont au projet concerné - voir aussi l'entrée
`composer audit` déjà documentée dans `composer.json` pour une exception
connue et justifiée).

## Pratiques déjà en place

Ce projet a déjà fait l'objet de plusieurs audits de sécurité documentés dans
`TODO.md` : migration `sha1()/md5()` → `password_hash()`/`password_verify()`
(ÉTAPE K), durcissement anti brute-force (`RateLimiter`, ÉTAPE L), audit des
chemins `require`/`include`/`file_get_contents()` dérivés d'une entrée
utilisateur (ÉTAPE H), audit du `QueryBuilder` contre l'injection SQL
(ÉTAPE B), audit des secrets codés en dur et dans l'historique git (ÉTAPES S
et U). Le Chantier v8.2 (voir `TODO.md`) ajoute un audit ciblé sur la couche
HTTP/Auth (CSRF, désérialisation, gestion de session) en complément de
l'audit de l'ORM mené au Chantier v8.1.
