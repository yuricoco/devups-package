<?php

namespace devups\ModuleConfig\Controller;

use dclass\devups\Controller\Controller;

class ConfigurationController extends Controller{

    public function listView(){

        $this->datatable = \ConfigurationTable::init(new \Configuration())->buildindextable();

        self::$jsfiles[] = \Configuration::classpath('Resource/js/configurationCtrl.js');

        $this->entitytarget = 'Configuration';
        $this->title = "Manage Configuration";
        
        $this->renderListView();

    }

    public function datatable() {
    
        return ['success' => true,
            'datatable' => \ConfigurationTable::init(new \Configuration())->router()->getTableRest(),
        ];
        
    }

    public function formView($id = null)
    {
        $configuration = new \Configuration();
        $action = __env.("admin/api/configuration/create");
        if ($id) {
            $action = __env.("admin/api/configuration/update?id=" . $id);
            $configuration = \Configuration::find($id);
        }

        return ['success' => true,
            'form' => \ConfigurationForm::init($configuration, $action)
                ->buildForm()
                ->addDformjs()
                ->renderForm(),
        ];
    }

    public function createAction($configuration_form = null ){
        extract($_POST);

        $configuration = $this->form_fillingentity(new \Configuration(), $configuration_form);
        if ( $this->error ) {
            $response = \Response::fail()->set('configuration', $configuration);
            foreach ($this->error as $field => $message) {
                $response->error($field, $message);
            }
            $response->response();
        }

        $id = $configuration->__insert();
        \Response::success()
            ->set('configuration', $configuration)
            ->set('tablerow', \ConfigurationTable::init()->router()->getSingleRowRest($configuration))
            ->message(t('Configuration ajoutée avec succès!'))
            ->response();

    }

    public function updateAction($id, $configuration_form = null){
        extract($_POST);

        $configuration = $this->form_fillingentity(new \Configuration($id), $configuration_form);

        if ( $this->error ) {
            $response = \Response::fail()->set('configuration', $configuration);
            foreach ($this->error as $field => $message) {
                $response->error($field, $message);
            }
            $response->response();
        }

        $configuration->__update();
        \Response::success()
            ->set('configuration', $configuration)
            ->set('tablerow', \ConfigurationTable::init()->router()->getSingleRowRest($configuration))
            ->message(t('Configuration mise à jour avec succès!'))
            ->response();

    }
    

    public function detailView($id)
    {

        $this->entitytarget = 'Configuration';
        $this->title = "Detail Configuration";

        $configuration = \Configuration::find($id);

        $this->renderDetailView(
            \ConfigurationTable::init()
                ->builddetailtable()
                ->renderentitydata($configuration)
        );

    }
    
    public function deleteAction($id){

        $configuration = \Configuration::find($id);
        $configuration->__delete();

        \Response::success()->message(t('Item deleted successfully'))->response();

    }


    public function deletegroupAction($ids)
    {

        \Configuration::where("this.id")->in($ids)->delete();

        \Response::success()->response();

    }

    public function buildAction()
    {
        \Configuration::buildConfig();
        \Response::success()->response();
    }

}

// ETAPE 5.2 (v8.0) : alias de compatibilite - voir TODO.md "LOT 5.2".
class_alias(ConfigurationController::class, 'ConfigurationController');
