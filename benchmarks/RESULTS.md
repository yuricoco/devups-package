# Résultats (Chantier v8.2, LOT 7)

Mesuré le 2026-12-11, poste de développement Windows, PHP 8.4.28 (NTS),
`php -S` (serveur de développement intégré), 300 requêtes, concurrence 5,
après 10 requêtes d'échauffement. Méthode et limites : voir `README.md`.

## Avec OPcache activé (chiffre à retenir)

| Cible | req/s | p50 | p95 | p99 |
|---|---|---|---|---|
| Devups (`/bench-hello`) | 52.2 | 94.9 ms | 116.6 ms | 121.6 ms |
| Slim (`/hello`) | 216.7 | 23.5 ms | 32.4 ms | 35.1 ms |

Slim ~4,2x plus rapide sur cette route minimale. Écart attendu : Devups
charge à chaque requête l'ensemble de ses modules/entités déclarés
(`dclass/` + `src/` - routeur, ORM, droits, logs...) même pour une route
qui n'en a besoin d'aucun, alors que Slim ne charge que son propre
routeur minimal. C'est le coût d'être un framework "batteries incluses"
(back-office, ORM, droits, CMS... prêts à l'emploi) plutôt qu'un
micro-framework - à mettre en regard de ce que ce coût évite de
redévelopper (voir README racine).

## Sans OPcache (pour mesurer son effet, jamais la config recommandée)

| Cible | req/s | p50 | p95 | p99 |
|---|---|---|---|---|
| Devups (`/bench-hello`) | 6.0 | 808.2 ms | 968.9 ms | 1245.2 ms |
| Slim (`/hello`) | 41.8 | 117.1 ms | 158.1 ms | 170.4 ms |

**OPcache apporte ~8,7x à Devups** (6.0 -> 52.2 req/s) contre ~5,2x à Slim
(41.8 -> 216.7 req/s) : la compilation PHP répétée à chaque requête pèse
plus sur un plus gros classmap (Devups) que sur un petit (Slim) - ce qui
confirme que l'écart sans OPcache (ci-dessus, ~7x) exagère l'écart réel
en production (où OPcache est la norme, ~4,2x). Toute mesure future de ce
benchmark doit donc explicitement reporter la configuration OPcache
utilisée, jamais seulement "req/s".

## Pour aller plus loin

- Comparer aussi Symfony/Laravel (plus proches de Devups en périmètre)
  sur une route équivalente - réutiliser `bench.php` tel quel.
- Mesurer une route qui touche réellement l'ORM (ex. un `find()` simple)
  plutôt qu'un hello world pur, pour un chiffre plus représentatif d'un
  usage réel.
- Lancer sous PHP-FPM + nginx (plusieurs workers) plutôt que `php -S`
  pour un chiffre comparable à une mise en production réelle.
