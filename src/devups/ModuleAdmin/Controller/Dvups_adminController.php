<?php

namespace devups\ModuleAdmin\Controller;

use dclass\devups\Controller\Controller;

class Dvups_adminController extends Controller
{

    /**
     * @var array
     */
    private $err;

    function __construct()
    {
        $this->err = array();
    }

    public function resetcredential($id)
    {

        $dvups_admin = \Dvups_admin::find($id);
        $password = $dvups_admin->generatePassword();
        $dvups_admin->setPassword($password);
//        $dvups_admin->setLogin();
        $dvups_admin->generateLogin();

        $dvups_admin->__save();
        redirect('/admin/devups/ModuleAdmin/dvups-admin/added?login=' . $dvups_admin->getLogin() . "&password=" . $password);

    }

    public function deconnexionAction()
    {

        // ETAPE K.3 : invalide le token "remember me" cote serveur AVANT de
        // detruire la session - un cookie vole ne doit plus jamais pouvoir
        // relancer une session apres une deconnexion explicite.
        if (isset($_SESSION[ADMIN])) {
            $current = unserialize($_SESSION[ADMIN]);
            if ($current instanceof \Dvups_admin && $current->getId())
                \Dvups_admin::find($current->getId())->clearRememberToken();
        }

        $_SESSION[ADMIN] = array();
        unset($_SESSION[LANG]);
        unset($_SESSION[ADMIN]);
        unset($_SESSION[dv_role_permission]);
        unset($_SESSION[dv_role_navigation]);
        //session_destroy();

        if (isset($_COOKIE[ADMIN])) {
            \DClass\lib\Util::clearcookie(ADMIN);
            \DClass\lib\Util::clearcookie(ADMIN."_login");
            \DClass\lib\Util::clearcookie(ADMIN."_remember");
        }

        redirect( route('admin/login.php'));
    }

    public static function initSession(\User $user, $remember_me = null){

    }

    static function restartsessionAction()
    {

        if (!isset($_COOKIE[ADMIN]) || !isset($_COOKIE[ADMIN."_login"])  || !isset($_COOKIE[ADMIN."_remember"]) )
            return 0;

        if(isset($_SESSION[ADMIN]))
            return 0;

        // ETAPE K.3 : le cookie ne contient plus le hash du mot de passe -
        // un token aleatoire dont seul le hash (sha256) est compare a celui
        // stocke en base, avec expiration et rotation a chaque usage.
        $admin = \Dvups_admin::where("this.login", $_COOKIE[ADMIN."_login"])->first();

        if ($admin->getId() && $admin->verifyRememberToken($_COOKIE[ADMIN."_remember"])) {

            // Chantier v8.2, LOT 6 : meme raison que connexionAction() -
            // cette branche authentifie aussi la session (via le cookie
            // "remember me"), donc tout aussi exposee a une fixation de
            // session sans cette regeneration.
            session_regenerate_id(true);

//            Dvups_roleController::getNavigationAction($admin);
            $_SESSION[ADMIN] = serialize($admin);
            $newToken = $admin->issueRememberToken();
            \DClass\lib\Util::setcookie(ADMIN."_remember", $newToken);
            return 1;
            //header("location: " . __env ."/admin". $url);
        } else {
            \DClass\lib\Util::clearcookie(ADMIN);
            \DClass\lib\Util::clearcookie(ADMIN."_login");
            \DClass\lib\Util::clearcookie(ADMIN."_remember");
            redirect(route("admin/"));
        }
        die;
    }

    public function connexionAction()
    {
        if (!isset($_POST['login']) and $_POST['login'] != '' and !isset($_POST['password'])) {
            redirect( __env . "admin/login.php?error=Entré le login et le mot de passe.");
        }
        extract($_POST);

        // ETAPE L.1 : limite par compte ET par IP, independamment du
        // resultat de l'authentification - un attaquant qui essaie des
        // identifiants au hasard doit etre bloque, pas seulement un compte
        // existant dont le mot de passe est errone.
        $ipLimiter = new \RateLimiter('login_admin_ip:' . (\DClass\lib\Util::get_IP_address() ?? 'unknown'), RATE_LIMIT_LOGIN_WINDOW_SECONDS, RATE_LIMIT_LOGIN_MAX_ATTEMPTS_IP);
        $loginLimiter = new \RateLimiter('login_admin:' . strtolower((string)$login), RATE_LIMIT_LOGIN_WINDOW_SECONDS, RATE_LIMIT_LOGIN_MAX_ATTEMPTS);

        if ($ipLimiter->tooManyAttempts() || $loginLimiter->tooManyAttempts())
            redirect( __env . "admin/login.php?err=" . 'Trop de tentatives, veuillez réessayer plus tard.');

        $admin = \Dvups_admin::select()->where('login', $login)->first();

        if (!$admin->getId() || !$admin->verifyPassword($password)) {
            $ipLimiter->hit();
            $loginLimiter->hit();
            redirect( __env . "admin/login.php?err=" . 'Login ou mot de passe incorrect.');
        }

        $ipLimiter->clear();
        $loginLimiter->clear();

        // Chantier v8.2, LOT 6 (audit securite HTTP/Auth) : regenere
        // l'identifiant de session AVANT de l'authentifier - sans cela, un
        // PHPSESSID fixe par un attaquant avant la connexion (fixation de
        // session) reste valide et devient authentifie a la place de la
        // victime, sans jamais connaitre son mot de passe. true = detruit
        // l'ancien fichier de session cote serveur (pas seulement un
        // nouvel id qui pointerait sur les memes donnees).
        session_regenerate_id(true);

//        Dvups_roleController::getNavigationAction($admin);
        $_SESSION[ADMIN] = serialize($admin);

        $admin->setLastloginAt(date("Y-m-d H:i:s"));
        $admin->__update(["lastlogin_at" => date("Y-m-d H:i:s")]);

        if ($admin->getFirstconnexion()) {
            redirect(\Dvups_admin::classview("dvups-admin/complete-registration?id=" . $admin->getId()));
            return;
        }

        if (isset($remember_me)) {
            // ETAPE K.3 : plus jamais le hash du mot de passe en cookie - un
            // token aleatoire dont seul le hash est stocke en base.
            $token = $admin->issueRememberToken();
            \DClass\lib\Util::setcookie(ADMIN, 1);
            \DClass\lib\Util::setcookie(ADMIN."_login", $admin->getLogin());
            \DClass\lib\Util::setcookie(ADMIN."_remember", $token);
        }

        //return array('success' => false, "err" => 'Login ou mot de passe incorrect.');

        //$admin->collectDvups_role();

        $_SESSION[CSRFTOKEN] = serialize($admin);
        //$_SESSION[LANG] = $_POST['lang'];
        //dv_dump($login, $password, $admin);
        // ETAPE 7.x : ramene vers la page que l'utilisateur voulait voir
        // avant d'etre redirige vers le login (voir Router::manage() et
        // login.php, qui transmettent ce parametre jusqu'ici) au lieu du
        // tableau de bord fixe. \Request::get() (Request::$uri_get_param,
        // rempli par Request::collectUrlParam() depuis REQUEST_URI), pas
        // $_GET brut qui reste vide sur ces routes admin/* servies via le
        // repli PATH_INFO de index.php (meme raison que tout le reste du
        // routeur, qui ne lit jamais $_GET directement non plus).
        $redirect = dv_valid_local_redirect(\Request::get('redirect') ?: null);
        redirect($redirect ?? (__env . "admin/dashboard"));

//        return array('success' => true,
//            'url' => 'index.php',
//            'detail' => 'detail de l\'action.');
    }


    public function createAction()
    {
        if ($this->forbidIfCannotFor('create', 'Dvups_admin'))
            return ['success' => false, 'detail' => t('Action non autorisee')];

        extract($_POST);
        $this->err = array();

        $dvups_admin = $this->form_generat(new \Dvups_admin(), $dvups_admin_form);

        if ($this->error) {
            return array('success' => false,
                'dvups_admin' => $dvups_admin,
                'action_form' => 'create',
                'error' => $this->error);
        }

        $password = $dvups_admin->generatePassword();
        $dvups_admin->setPassword($password);
        $dvups_admin->setLogin($dvups_admin->generateLogin());

        $id = $dvups_admin->__insert();

        // create curl resource
        // $this->sendmail($password, $dvups_admin);

        return array('success' => true, // pour le restservice
            'dvups_admin' => $dvups_admin,
            'tablerow' => \Dvups_adminTable::init()->buildindextable()->getSingleRowRest($dvups_admin),
            'redirect' => '/admin/devups/ModuleAdmin/dvups-admin/added?login=' . $dvups_admin->getLogin() . "&password=" . $password, // pour le web service
            'detail' => ''); //Detail de l'action ou message d'erreur ou de succes

    }

    public function updateAction($id)
    {
        if ($this->forbidIfCannotFor('update', 'Dvups_admin'))
            return ['success' => false, 'detail' => t('Action non autorisee')];

        // Seul le role maitre peut changer le role d'un admin, meme si
        // l'acteur a 'update' sur Dvups_admin pour autre chose (son profil,
        // son login...). On force silencieusement le role actuel plutot que
        // de refuser toute la requete : le reste de la mise a jour reste
        // valide. $dvups_admin est construit a neuf (id seul, pas hydrate) :
        // retirer la cle au lieu de la forcer laisserait la relation sans
        // valeur et __update() l'ecrirait a null (role perdu, pas "inchange").
        if (!$this->isMasterAdmin()) {
            $currentRoleId = \Dvups_admin::find($id)->dvups_role->getId();
            $_POST['dvups_admin_form']['dvups_role.id'] = $currentRoleId;
        }

        extract($_POST);
        $this->err = array();

        $dvups_admin = $this->form_generat(new \Dvups_admin($id), $dvups_admin_form);

        if ($this->error) {
            return array('success' => false,
                'testentity' => $dvups_admin,
                'action_form' => 'create',
                'error' => $this->error);
        }

        $dvups_admin->__update();

        return array('success' => true, // pour le restservice
            'dvups_admin' => $dvups_admin,
            'tablerow' => \Dvups_adminTable::init()->buildindextable()->getSingleRowRest($dvups_admin),
            'detail' => ''); //Detail de l'action ou message d'erreur ou de succes

    }

    public function formView($id = null)
    {
        if ($this->forbidIfCannotFor('read', 'Dvups_admin'))
            return ['success' => false, 'detail' => t('Action non autorisee')];

        $dvups_admin = new \Dvups_admin();
        $action = __env . ("admin/api/dvups_admin/create");
        if ($id) {
            $action = __env . ("admin/api/dvups_admin/update?id=" . $id);
            $dvups_admin = \Dvups_admin::find($id);
            //$dvups_admin->collectDvups_role();
        }

        return ['success' => true,
            'form' => \Dvups_adminForm::__renderForm($dvups_admin, $action, true),
        ];
    }

    public function datatable($next, $per_page)
    {
        if ($this->forbidIfCannotFor('read', 'Dvups_admin'))
            return ['success' => false, 'detail' => t('Action non autorisee')];

        return ['success' => true,
            'datatable' => \Dvups_adminTable::init(new \Dvups_admin())->buildindextable()->getTableRest(),
        ];
    }

    public function listView($next = 1, $per_page = 10)
    {
        if ($this->forbidIfCannotFor('read', 'Dvups_admin')) {
            echo json_encode(['success' => false, 'detail' => t('Action non autorisee')]);
            die;
        }

        //self::$jsfiles[] = Client::classpath('Resource/js/dvups_roleCtrl.js');

        $this->datatable = \Dvups_adminTable::init(new \Dvups_admin())->buildindextable();

        $this->entitytarget = 'dvups_admin';
        $this->title = "Manage Admin";

        $this->renderListView();

    }

    public function deleteAction($id)
    {
        if ($this->forbidIfCannotFor('delete', 'Dvups_admin'))
            return ['success' => false, 'detail' => t('Action non autorisee')];

        $admin = \Dvups_admin::find($id);
        $admin->__delete();
        return ["success" => true];
    }

    public function completeRegistration($id)
    {
        // if ()
        self::$sidebar = false;
        $admin = \Dvups_admin::find($id);
        $action = "/admin/devups/ModuleAdmin/dvups-admin/complete?id=" . $id;
        //return compact("admin", "action");
        \Genesis::renderView('admin.dvups_admin.complete_registration', compact("admin", "action"));

    }

    public function complete($id)
    {
        $admin = \Dvups_admin::find($id);
        $error = "";
        extract($_POST);
        if ($newpwd == $confimnewpwd) {

            if ($admin->verifyPassword($currentpwd)) {
                $admin->setPassword($newpwd);
                $admin->firstconnexion = 0;
                $admin->clearRememberToken();
                $admin->__update();

                unset($_SESSION[ADMIN]);
                redirect(__env."admin/");

            } else {
                $error = 'Incorrect Current password!';
            }
        } else
            $error = 'Incorrect confirmation password! It must be the same as the new password';

        self::$sidebar = false;
        $action = "/admin/devups/ModuleAdmin/dvups-admin/complete?id=" . $id;
        \Genesis::renderView('admin.dvups_admin.complete_registration', compact("admin", "action", "error"));
    }

    public function profile()
    {
        $admin = getadmin();
        \Genesis::renderView('admin.dvups_admin.profile', ["admin" => $admin]);

    }

    public function added()
    {
        $admin = getadmin();
        \Genesis::renderView('admin.dvups_admin.added');

    }
    public function credential()
    {
        \Genesis::renderView('admin.dvups_admin.credential', ["admin" => \Dvups_admin::find(getadmin()->getId())], "profile");
    }
    public function changepwd()
    {
        \Genesis::renderView('admin.dvups_admin.changepwd', ["detail" => ""], 'list');

    }

    public function changepassword()
    {
//        $adminDao = new AdminDAO();
        $dvups_admin = \Dvups_admin::find(getadmin()->getId());
        extract($_POST);
        if ($dvups_admin->verifyPassword($oldpwd)) {
            $dvups_admin->clearRememberToken();
            $dvups_admin->__update("password", dv_hash_password($newpwd));
            $data = array('success' => true, // pour le restservice
                'redirect' => \Dvups_admin::classpath() . 'dvups-admin/profile?detail=password updated successfully', // pour le web service
                'detail' => '');
        } else {
            $data = array('success' => false, // pour le restservice
                'detail' => 'mot de passe incorrect');
        }
        \Genesis::renderView('admin.dvups_admin.changepwd', $data);
    }

}

// ETAPE 5.2 (v8.0) : alias de compatibilite - voir TODO.md "LOT 5.2".
class_alias(Dvups_adminController::class, 'Dvups_adminController');
