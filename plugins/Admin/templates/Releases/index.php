<?php
/** @var \App\View\AppView $this */
$this->assign('title', __('Unreleased changes'));
?>
<?= $this->Interact->render('Admin.Releases', loading: 'defer', placeholder: 'Admin.Loading/releases');
