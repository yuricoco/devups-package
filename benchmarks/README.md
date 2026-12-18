# Benchmark Devups vs Slim (Chantier v8.2, LOT 7)

Micro-benchmark **simple et reproductible**, pas une preuve de performance
absolue : compare le cout d'une route "hello world" en JSON sur Devups et
sur [Slim](https://www.slimframework.com/) (micro-framework PHP), sous le
**meme execution model** (serveur de developpement integre `php -S`, meme
machine, meme run de PHP) pour que la comparaison reste equitable.

## Ce qui est compare

- **Devups** : `GET /bench-hello` -> `route/App::benchHelloView()`
  (ajoutee pour ce benchmark, voir son commentaire) - passe par le
  bootstrap complet de Devups (`header.php` : session, chargement de
  tous les modules/entites, routeur), sans base de donnees ni rendu
  Blade, pour isoler le cout du **framework** de celui de l'ORM/du
  templating.
- **Slim** : `GET /hello` -> `benchmarks/slim-app/public/index.php` -
  application Slim minimale, dediee a ce benchmark (jamais publiee,
  jamais deployee), meme forme de reponse (`{"hello":"world"}`).

Les deux routes renvoient un JSON strictement equivalent ; la seule
difference mesuree est le **cout de bootstrap** de chaque framework.

## Pourquoi Slim et pas Symfony/Laravel

Slim choisi comme premier point de comparaison ("au moins un concurrent",
cf. l'objectif de ce lot) : installation minimale (2 paquets,
`composer.json` dedie dans `benchmarks/slim-app/`), pas de base de
donnees necessaire, point de depart le plus proche d'une mesure "cout du
routeur/bootstrap" isolee. Symfony/Laravel (plus proches de Devups en
perimetre - ORM, templating, back-office) sont des points de comparaison
naturels pour un chantier de benchmark **dedie et plus complet** - a
ouvrir separement si besoin, en reutilisant `bench.php` tel quel.

## Reproduire

```bash
# 1. Dependances du comparateur Slim (jamais ajoutees au composer.json
#    principal de Devups - projet separe, voir benchmarks/slim-app/composer.json)
cd benchmarks/slim-app && composer install && cd ../..

# 2. Demarrer les deux applications (ports au choix, ici 8899/8898)
cp .env.example .env   # si pas deja fait, a la racine du depot
php -d zend_extension=opcache -d opcache.enable=1 -d display_errors=0 \
    -S 127.0.0.1:8899 -t .  > /tmp/devups.log 2>&1 &
php -d zend_extension=opcache -d opcache.enable=1 -d display_errors=0 \
    -S 127.0.0.1:8898 -t benchmarks/slim-app/public > /tmp/slim.log 2>&1 &

# 3. Lancer le generateur de charge (aucune dependance externe, curl_multi)
php benchmarks/bench.php http://127.0.0.1:8899/bench-hello 300 5
php benchmarks/bench.php http://127.0.0.1:8898/hello        300 5
```

`bench.php` n'a besoin que de PHP + l'extension `curl` (deja requise par
Devups) - jamais de `wrk`/`ab`/`k6` a installer separement. Il echauffe
chaque cible (10 requetes hors mesure) avant de mesurer req/s et les
percentiles de latence (p50/p95/p99) sur `curl_multi` avec la
concurrence demandee.

## Limites assumees (a lire avant de comparer les chiffres a autre chose)

- **`php -S` est un serveur de developpement MONO-PROCESSUS** : il traite
  les requetes les unes apres les autres, jamais en parallele, quelle que
  soit la "concurrence" demandee a `bench.php`. Les deux cibles tournent
  sous la MEME contrainte (comparaison relative toujours valide), mais
  aucun chiffre ici n'est comparable a un deploiement de production
  (PHP-FPM + nginx/Apache, plusieurs workers).
- **OPcache change radicalement le resultat** - mesure explicitement les
  deux cas (voir `RESULTS.md`) : sans lui, chaque requete recompile tout
  le code PHP touche a partir de zero, ce qui penalise disproportionnellement
  Devups (classmap `dclass/` + `src/` nettement plus gros que celui de
  Slim) par rapport au cout reel en production (ou OPcache est la norme).
  **Le chiffre a retenir est celui AVEC OPcache.**
- Un seul poste de developpement Windows, pas un environnement cloud
  dedie au benchmark - les chiffres absolus varient d'une machine a
  l'autre ; c'est le rapport Devups/Slim et la methode qui comptent, pas
  les millisecondes exactes.
- `benchmarks/` est un dossier de test isole : `slim-app/` n'est JAMAIS
  ajoute aux dependances principales de Devups (`composer.json` racine
  inchange), et `route/App::benchHelloView()` n'est appelee par rien
  d'autre que ce benchmark.
