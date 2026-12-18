<?php

/**
 * Rejoue 2026_11_09_v71_a5_unique_constraints.php : sur une base creee par
 * schema:update, cette migration a ete marquee comme faite sans etre jouee, et
 * Doctrine 3 ignorait les contraintes declarees dans #[ORM\Table]. Les trois index
 * manquaient donc. Idempotent ; s'arrete sans rien modifier s'il y a des doublons.
 */
return require __DIR__ . '/2026_11_09_v71_a5_unique_constraints.php';
