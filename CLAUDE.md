# Conventions Devups pour un agent IA

Ce fichier s'applique à **tout projet généré depuis ce dépôt** (`composer create-project spacekola/devups ...`), pas seulement au framework lui-même. Devups prévoit des emplacements précis pour le code complémentaire ; une classe créée au mauvais endroit (ex. `app/Services/`, `src/Helpers/`, un nouveau dossier ad hoc) casse ces conventions sans apporter de valeur.

Avant de créer une nouvelle classe, se poser la question dans cet ordre :

1. **C'est une entité (ORM) ?** → générée depuis un datacore (`*Core.json`), dans `src/<composant>/<Module>/Entity/`. Ne jamais écrire une entité à la main ailleurs : passer par `php devups core:g:module ...` (voir README.md section "Premier module").
2. **C'est une classe parente partagée par plusieurs entités** (colonnes ou comportement communs, `#[ORM\MappedSuperclass]`) ? → `dclass/extends/` (ex. `UserCore`, `ImageCore`, `Dv_langCore`). C'est un emplacement pour un **petit nombre de classes volontairement partagées**, pas une classe parente créée pour une seule entité : par défaut, une entité générée `extends \Model` directement (voir `src/devups/ModuleLog/Entity/Dvups_log.php` pour l'exemple le plus simple) ; elle n'étend une classe de `dclass/extends/` que si elle a vraiment besoin de ce comportement commun (voir `src/devupsfront/ModuleUser/Entity/User.php extends \UserCore`).
3. **C'est un contrôleur ?** → `src/<composant>/<Module>/Controller/` (`Controller`, `FrontController`, selon le besoin - voir `dclass/devups/Controller/`).
4. **C'est une classe de traitement technique** (utilitaire, logique transverse qui n'est ni une entité, ni un contrôleur, ni une annotation de routage) ? → `dclass/lib/` (ex. `DMail`, `DPdf`, `HZip`, `Util`, `SimpleXLSX`). Les annotations de routage/sécurité (`@Api`, `@Auth`, `@GET`...) vivent spécifiquement dans `dclass/lib/annotation/`.

Si aucun de ces cas ne correspond vraiment (rare), rester cohérent avec la structure existante (`README.md`, section "Organisation") plutôt que de créer un nouveau dossier racine.

## Pourquoi

Un agent IA qui ne connaît pas ces conventions a tendance à créer des classes complémentaires un peu n'importe où (nouveaux dossiers, classes parentes ad hoc par entité, utilitaires dispersés). Ce fichier existe pour que ce réflexe reste aligné avec les emplacements que Devups prévoit déjà, dans ce dépôt comme dans tout projet qui en dérive.
