<?php

/**
 * Script autonome (lance dans son propre processus PHP par DMailWithoutEmaillogTest)
 * pour verifier que DMail::sendMail() ne plante pas quand l'application
 * cliente garde sa propre entite Emaillog sans logSuccess()/logFailure()
 * (INSTALL-NOTES.md #17). Doit tourner APRES le bootstrap complet mais
 * AVANT toute reference a la classe globale \Emaillog, pour que le stub
 * ci-dessous gagne face a l'autoload par nom court (EntityNaming) - la
 * vraie entite devupscms\ModuleReporting\Entity\Emaillog reste chargee
 * normalement par src/requires.php, seul l'alias global est remplace.
 *
 * Usage : APP_PROD=1 MAIL_HOST=127.0.0.1 MAIL_PORT=1 php trigger_dmail_without_emaillog.php
 */

require __DIR__ . '/../../../config/dependanceInjection.php';
require __DIR__ . '/../../../lang.php';
require __DIR__ . '/../../../src/requires.php';

class Emaillog
{
    // Application cliente qui a garde sa propre entite Emaillog, sans les
    // methodes logSuccess()/logFailure() que DMail appelle.
}

$dm = new DMail();
$dm->view = 'this-view-does-not-exist-' . uniqid();
$dm->setObject('sujet de test');
$dm->addReceiver('dest@example.test', 'Destinataire');

$result = $dm->sendMail();

echo "DMAIL_RAN_WITHOUT_FATAL\n";
echo 'success=' . var_export($result['success'] ?? null, true) . "\n";
