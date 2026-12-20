<?php
/** @var \App\View\AppView $this */
$this->assign('title', __('Core and plugin branches'));
?>
<?= $this->Interact->render('Admin.CoreBranches', loading: 'defer', placeholder: 'Admin.Loading/core_branches');
