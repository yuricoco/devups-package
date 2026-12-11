<?php

require __DIR__ . '/../config/load_constants.php';
// dv_valid_local_redirect() seulement (pas tout config/dependanceInjection.php
// - login.php reste volontairement leger, sans DB/autoload Composer).
require __DIR__ . '/../dclass/dvups_functions.php';
define('VENDOR', __env . 'admin/vendors/');
define('assets', __env . 'admin/assets/');

$redirect = dv_valid_local_redirect($_GET['redirect'] ?? null);
$action = __env.'admin/devups/ModuleAdmin/dvups-admin/connexion-action'
    . ($redirect ? '?redirect=' . urlencode($redirect) : '');

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <!-- iso-8859-1  -->
    <meta name="author" content="spacekola">
    <title class="mdi mdi-sort-variant">Dashboard | Dvups Admin</title>
    <!-- Favicons -->
    <link href="<?= __env; ?>favicon.png" rel="icon">
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta http-equiv="Content-Language" content="en">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <meta name="viewport"
          content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, shrink-to-fit=no"/>
    <meta name="description" content="This is an example dashboard created using build-in elements and components.">
    <meta name="msapplication-tap-highlight" content="no">
    <link rel="stylesheet" href="<?= __env; ?>admin/main.css">
</head>

<body>

<div class="app-container app-theme-white body-tabs-shadow fixed-sidebar fixed-header">

    <div class="app-main">
        <div class="container">
            <div style="width: 400px; margin: auto" class="loginbox">

                <div class="login-left">
                    <img class="img-fluid" src="<?= __env; ?>logo-long.png" alt="Logo">
                </div><hr >
                <div class="login-panel panel panel-default">
                    <div class="panel-heading">

                        <h1>Login</h1>
                        <p class="account-subtitle">Access to our dashboard</p>

                        <?php if (isset($_GET["err"])){ ?>
                            <div class="alert alert-warning"><?= $_GET["err"] ?></div>
                        <?php } ?>
                    </div>
                    <div class="panel-body">
                        <form role="form" method="post" action="<?= $action; ?>">
                            <fieldset>
                                <div class="form-group">
                                    <input class="form-control" placeholder="Login" name="login" type="text"
                                           autofocus/>
                                </div>
                                <div class="form-group">
                                    <input class="form-control" placeholder="Password" name="password"
                                           type="password"
                                           value=""/>
                                </div>
                                <div class="remember">
                                    <div class="checkbox">
                                        <label>
                                            <input name="remember_me" type="checkbox">
                                            Remember me
                                        </label>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-lg btn-success btn-block">Se
                                    connecter
                                </button>
                            </fieldset>
                        </form>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script src="<?= assets; ?>scripts/main.js"></script>
<!-- End custom js for this page-->

<!-- endinject -->
</body>

</html>
