<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

// ETAPE 2 (v8.0) : philo/laravel-blade (abandonne, epinglait illuminate/view
// ~5) retire - le bootstrap du moteur de vues (Container/Filesystem/
// Dispatcher/EngineResolver/FileViewFinder/Factory, directive @tt) vit
// desormais dans Devups\View (dclass/devups/View.php), construit
// directement sur illuminate/view ^11. BladeD reste l'alias historique
// utilise par Genesis/Controller/Request - meme comportement, meme API
// publique (->view()->make($view, $data)->render()).
class BladeD extends \Devups\View
{
}

/**
 * Description of Genesis
 *
 * @author azankang
 */
class Genesis
{

    public static function top_action($action, $statefull = false)
    {
        $action = strtolower($action);
        $index_ajouter = "index.php?path=$action/_new";
        $index_modifier = "$action/index";

        $rigths = getadmin()->availableentityright($action);
        $entityrigths = ['create']; //Dvups_entity::getRigthOf($action);
        $top_action = '';

//        if($action === 'product_storage')
//            dv_dump($rigths);
        $uploadmethod = 'createAction';
        $reflection = new ReflectionClass($action);
        $entity = $reflection->newInstance();
        if (method_exists($entity, $uploadmethod)) {
            $top_action .= call_user_func(array($entity, $uploadmethod));
        } elseif ($entityrigths) {
            // first we check if create action is available for the entity
            if (in_array('create', $entityrigths)) {
                // next we check if the user has create right for this entity
                if (in_array('create', $rigths)) {
                    //if (in_array('create', $_SESSION['action'])){
                    if (!$statefull)
                        $top_action .= '<button data-toggle="modal" data-target="#' . $action . 'modal" id="model_new" onclick="model._new()"  class="btn btn-success" ><i class="fa fa-plus"></i> add</button>';
                    else
                        $top_action .= '<a href="' . $index_ajouter . '" class="btn btn-success" ><i class="fa fa-plus"></i> add</a>';

                }
                //$top_action .= '<a id="model_new" href="' . $index_ajouter . '" data-toggle="modal" data-target="#' . $action . 'modal"   class="btn btn-default" ><i class="fa fa-plus"></i> add</a>';
            }
        } elseif (isset($_SESSION[dv_role_permission])) {
            if (in_array('create', $_SESSION[dv_role_permission])) {
                if (!$statefull) // data-toggle="modal" data-target="#'.$action.'modal"
                    $top_action .= '<button id="model_new" onclick="model._new()"  class="btn btn-success" ><i class="fa fa-plus"></i> add</button>';
                else
                    $top_action .= '<a href="' . $index_ajouter . '" class="btn btn-success" ><i class="fa fa-plus"></i> add</a>';

            } else {
                $top_action .= "<span class='alert alert-info' >not rigth contact the administrator</span>";
            }
        }

        $top_action .= ' <button type="button" onclick="ddatatable._reload()"  class="btn btn-primary" ><i class="fa fa-spinner"></i> Reload</button>';

        //$top_action .= ' <a href="' . $index_modifier . '" target="_self" class="btn btn-primary" ><i class="fa fa-list"></i> Listing</a>';

        return $top_action;
    }

    public static function json_encode($value, $options = 0, $depth = 512)
    {
         header('Content-Type: application/json');

        global $_start;
        if (is_array($value)) {
            $_end = microtime(true);
            header("X-Exec-Time: " . ($_end - $_start));
        }
        echo json_encode($value, JSON_INVALID_UTF8_IGNORE , $depth);
        die;
    }

    public static function json_encode2($value, $options = 0, $depth = 512)
    {
        /*global $_start;
        if (is_array($value)) {
            $_end = microtime(true);
            $value["exectime"] = $_end - $_start;
        }*/

        echo json_encode($value, JSON_INVALID_UTF8_IGNORE , $depth);
    }

    public static function renderBladeView($view, $data = [], $action = "list", $redirect = false)
    {

        global $path;
        global $views;

        if ($redirect && $data['success']) {
            header('location: index.php?path=' . $path[ENTITY] . '/' . $data['redirect']);
        }

        if ($data) {
            $data["__navigation"] = "";//Genesis::top_action($action, $path[ENTITY]);
        }

        $blade = new BladeD([$views, admin_dir . 'views'], ROOT . "cache/views");
        echo $blade->view()->make($view, $data)->render();

    }

    public static function render($view, $data = [])
    {

        $compilate = [];
        if ($data) {
            if (key_exists(0, $data)) {
                foreach ($data as $el) {
                    foreach ($el as $key => $value) {
                        $compilate[$key] = $value;
                    }
                }
            } else {
                $compilate = $data;
            }
        }

        $blade = new BladeD([web_dir . "views", admin_dir . 'views'], ROOT . "cache/views");

        echo $blade->view()->make($view, $compilate)->render();
        return 1;
        //die;
    }

    public static function renderView($view, $data = [], $redirect = false)
    {

        global $viewdir, $moduledata;

        if ($redirect && isset($data['redirect'])) {
            header('location: ' . $data['redirect']);
        }

        $data["moduledata"] = $moduledata;//Genesis::top_action($action, $classroot);

        $blade = new BladeD($viewdir, ROOT . "cache/views");

        echo $blade->view()->make($view, $data)->render();
    }

    public static function getView($view, $data = [])
    {

        global $viewdir, $moduledata;

        $obLevel = ob_get_level();

        try {
            $blade = new BladeD($viewdir, ROOT . "cache/views");

            ob_start();
            echo $blade->view()->make($view, $data)->render();
            $viewhtml = ob_get_contents();
            ob_end_clean();
            return $viewhtml;
        }catch (Exception $e){
            // INSTALL-NOTES.md #18 : dv_dump($e) ecrivait la trace directement
            // dans la reponse (API/backoffice attendent du JSON) a la place
            // de la vue manquante - seule la journalisation doit rester.
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }
            \Log::error($e);
            return '';
        }
    }


}
