<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class CsvCartImport extends Module
{
    public function __construct()
    {
        $this->name = 'csvcartimport';
        $this->tab = 'front_office_features';
        $this->version = '1.0.0';
        $this->author = 'Candidate';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('CSV Cart Import');
        $this->description = $this->l('Allows customers to upload a CSV (reference + qty) to bulk add items to cart.');
    }

    public function install()
    {
        return parent::install()
            && $this->registerHook('displayCustomerAccount')
            && $this->registerHook('displayCustomerAccountForm'); //unused but can be used for future enhancements
    }

    public function uninstall()
    {
        return parent::uninstall();
    }

    /**
     * Adds link in "My Account" dashboard (PrestaShop 1.7).
     */
    public function hookDisplayCustomerAccount($params)
    {
        $this->context->smarty->assign(array(
            'csvcartimport_url' => $this->context->link->getModuleLink($this->name, 'import'),
        ));

        return $this->display(__FILE__, 'views/templates/front/my-account-link.tpl');
    }
}
