<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Controllers;

use Backend\Classes\Controller;
use Kladero\VeraTag\Bootstrap\HostAdapter;

final class Admin extends Controller
{
    public $requiredPermissions = ['kladero.veratag.manage'];
    public $bodyClass = 'compact-container';

    public function __construct()
    {
        parent::__construct();
        \BackendMenu::setContext('Kladero.VeraTag', 'veratag');
    }

    public function index(): void
    {
        $this->renderPage('general');
    }

    public function disclosures(): void
    {
        $this->renderPage('disclosures');
    }

    public function synchronization(): void
    {
        $this->renderPage('synchronization');
    }

    public function settings(): void
    {
        $this->renderPage('settings');
    }

    private function renderPage(string $page): void
    {
        $this->pageTitle = 'vera[tag]';
        \BackendMenu::setContextSideMenu($page);
        $this->vars['bootstrapJson'] = (new HostAdapter())->bootstrap($page);
        $this->addCss('/plugins/kladero/veratag/assets/admin/veratag-admin-ui.css');
        $this->addJs('/plugins/kladero/veratag/assets/admin/veratag-admin-ui.js', ['type' => 'module']);
    }
}
