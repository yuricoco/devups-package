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
            foreach ($this->error as $field => $message) {
                \Response::error($field, $message);
            }
            \Response::set('configuration', $configuration);
            return \Response::$data;
        }

        $id = $configuration->__insert();
        \Response::set('configuration', $configuration);
        \Response::set('tablerow', \ConfigurationTable::init()->router()->getSingleRowRest($configuration));
        \Response::message(t('Configuration ajoutée avec succès!'));
        return \Response::$data;

    }

    public function updateAction($id, $configuration_form = null){
        extract($_POST);

        $configuration = $this->form_fillingentity(new \Configuration($id), $configuration_form);

        if ( $this->error ) {
            foreach ($this->error as $field => $message) {
                \Response::error($field, $message);
            }
            \Response::set('configuration', $configuration);
            return \Response::$data;
        }

        $configuration->__update();
        \Response::set('configuration', $configuration);
        \Response::set('tablerow', \ConfigurationTable::init()->router()->getSingleRowRest($configuration));
        \Response::message(t('Configuration mise à jour avec succès!'));
        return \Response::$data;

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

        \Response::message(t('Item deleted successfully'));
        return \Response::$data;

    }


    public function deletegroupAction($ids)
    {

        \Configuration::where("this.id")->in($ids)->delete();

        return \Response::$data;

    }

    public function buildAction()
    {
        \Configuration::buildConfig();
        return  \Response::$data;
    }

}

// ETAPE 5.2 (v8.0) : alias de compatibilite - voir TODO.md "LOT 5.2".
class_alias(ConfigurationController::class, 'ConfigurationController');
