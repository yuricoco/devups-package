<?php

namespace devupscms\ModuleData\Controller;

use dclass\devups\Controller\Controller;

class StatusController extends Controller
{

    public function listView($next = 1, $per_page = 10)
    {

        $this->datatable = \StatusTable::init(new \Status())->buildindextable();

        self::$cssfiles[] = __admin . "plugins/jquery-ui-1.12.1/jquery-ui.min.css";
        self::$cssfiles[] = \Status::classpath('Resource/css/status.css');
        self::$jsfiles[] = __admin . "plugins/jquery-ui-1.12.1/jquery-ui.min.js";
        self::$jsfiles[] = \Status::classpath('Resource/js/statusCtrl.js');

        $this->entitytarget = 'Status';
        $this->title = "Manage Status";

        $this->renderListView();
    }

    public function datatable($next, $per_page)
    {

        return [
            'success' => true,
            'datatable' => \StatusTable::init(new \Status())->buildindextable()->getTableRest(),
        ];
    }

    public function formView($id = null)
    {
        $status = new \Status();
        $action = __env . ("admin/api/status/create");
        if ($id) {
            $action = __env . ("admin/api/status/update?id=" . $id);
            $status = \Status::find($id);
        }

        return [
            'success' => true,
            'form' => \StatusForm::init($status, $action)
                ->buildForm()
                ->addDformjs()
                ->renderForm(),
        ];
    }

    public function createAction($status_form = null)
    {
        extract($_POST);

        $status = $this->form_fillingentity(new \Status(), $status_form);
        if ($this->error) {
            return     array(
                'success' => false,
                'status' => $status,
                'action' => 'create',
                'error' => $this->error
            );
        }

        $status->dvid_lang = "fr";
        $id = $status->__insert();
        $status = \Status::find($id, 1);
        return     array(
            'success' => true,
            'status' => $status,
            'tablerow' => \StatusTable::init($status)->buildindextable()->getSingleRowRest($status),
            'detail' => ''
        );
    }

    public function updateAction($id, $status_form = null)
    {
        extract($_POST);

        $status = $this->form_fillingentity(new \Status($id), $status_form);

        if ($this->error) {
            return     array(
                'success' => false,
                'status' => $status,
                'action_form' => 'update&id=' . $id,
                'error' => $this->error
            );
        }

        $status->__update();
        return     array(
            'success' => true,
            'status' => $status,

            'tablerow' => \StatusTable::init()->buildindextable()->getSingleRowRest($status),
            'detail' => ''
        );
    }


    public function detailView($id)
    {

        $this->entitytarget = 'Status';
        $this->title = "Detail Status";

        $status = \Status::find($id);

        $this->renderDetailView(
            \StatusTable::init()
                ->builddetailtable()
                ->renderentitydata($status)
        );
    }

    public function deleteAction($id)
    {

        \Status::delete($id);
        return     array(
            'success' => true,
            'detail' => ''
        );
    }


    public function deletegroupAction($ids)
    {

        \Status::delete()->where("id")->in($ids)->exec();

        return array(
            'success' => true,
            'detail' => ''
        );
    }

    public function sortlistAction()
    {
        foreach ($_POST["positions"] as $i => $id) {
            \Status::where("this.id", $id)->update(["position" => $i + 1]);
        }
        \Response::success()->response();
    }

    public function cloneAction($id)
    {

        $status = \Status::find($id);
        $status->setId(null);
        $status->__insert();
        return     array(
            'success' => true,
            'status' => $status,
            'tablerow' => \StatusTable::init()->buildindextable()->getSingleRowRest($status),
            'detail' => ''
        );
    }
}

// ETAPE 5.2 (v8.0) : alias de compatibilite - voir TODO.md "LOT 5.2".
class_alias(StatusController::class, 'StatusController');
