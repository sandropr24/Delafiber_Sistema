<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($titulo ?? 'Inicio') ?> - Delafiber Gestión</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.min.css" rel="stylesheet" integrity="sha384-9zhnRArCpusIVIudEVdI3QmXKH9nCjEGc2rNvdcQ1utx3a3zbLtW3rBOeJ2PvupL" crossorigin="anonymous">
    <link href="<?= base_url('css/estilos.css') ?>?v=<?= filemtime(FCPATH . 'css/estilos.css') ?>" rel="stylesheet">
    <link rel="icon" href="<?= base_url('img/faviconDela.jpg') ?>">

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.min.js" integrity="sha384-ueC9FHE/gdG6Xjlev9kT8QDLO/Yskgm0nfhNXN+N1odFWNO4nxt2I0gz5PsbkJs2" crossorigin="anonymous"></script>

    <script src="<?= base_url('js/dialogos.js') ?>?v=<?= filemtime(FCPATH . 'js/dialogos.js') ?>"></script>
    <?= $this->renderSection('styles') ?>
    <link href="<?= base_url('css/interfaz.css') ?>?v=<?= filemtime(FCPATH . 'css/interfaz.css') ?>" rel="stylesheet">
</head>

<body>
    <?php
    $userRol = session()->get('rol') ?? '';
    $userName = session()->get('nombreusuario') ?? 'Usuario';
    $userEmail = session()->get('email') ?? 'Sin email';
    $userId = (int) session()->get('idusuario');
    $puedeVerServicios = (new \App\Services\PermissionService())->can($userId, 'servicios.ver');
    $resumenNotificaciones = ['notificaciones' => [], 'no_leidas' => 0];
    ?>

    <div class="d-flex">
        <nav id="sidebar">
            <div class="brand d-flex flex-column align-items-start py-3 px-3">
                <img src="<?= base_url('img/Delafiber.png') ?>" alt="Logo DELAFIBER" style="height: 32px; width: auto; object-fit: contain;">
                <small class="text-white-50 mt-1" style="font-size: 0.72rem; line-height: 1.2;">Gestión de ventas y inventario</small>
            </div>

            <div class="py-2">
                <div class="nav-section-title">Principal</div>
                <a href="<?= base_url('admin/dashboard') ?>" class="sidebar-link <?= url_is('admin/dashboard*') ? 'active' : '' ?>">
                    <i class="bi bi-grid-1x2-fill"></i>
                    <span>Dashboard</span>
                </a>

                <?php if (in_array($userRol, ['Administrador', 'Operador', 'Vendedor'], true)): ?>
                    <div class="nav-section-title">Operaciones & Stock</div>
                    <?php if ($userRol === 'Administrador'): ?>
                        <a href="<?= base_url('admin/locales') ?>" class="sidebar-link <?= url_is('admin/locales*') ? 'active' : '' ?>">
                            <i class="bi bi-building"></i>
                            <span>Almacenes</span>
                        </a>
                    <?php endif; ?>

                    <a href="<?= base_url('admin/catalogos') ?>" class="sidebar-link <?= url_is('admin/catalogos*') ? 'active' : '' ?>">
                        <i class="bi bi-tags"></i>
                        <span>Catálogos</span>
                    </a>

                    <a href="<?= base_url('admin/productos') ?>" class="sidebar-link <?= url_is('admin/productos*') ? 'active' : '' ?>">
                        <i class="bi bi-box-seam"></i>
                        <span>Productos</span>
                    </a>
                    <a href="<?= base_url('admin/kardex') ?>" class="sidebar-link <?= url_is('admin/kardex*') ? 'active' : '' ?>">
                        <i class="bi bi-journal-text"></i>
                        <span>Kardex & Stock</span>
                    </a>
                    <a href="<?= base_url('admin/entregas') ?>" class="sidebar-link <?= url_is('admin/entregas*') ? 'active' : '' ?>">
                        <i class="bi bi-send"></i>
                        <span>Entregas</span>
                    </a>
                    <a href="<?= base_url('admin/garantias') ?>" class="sidebar-link <?= url_is('admin/garantias*') ? 'active' : '' ?>">
                        <i class="bi bi-shield-check"></i>
                        <span>Garantías</span>
                    </a>

                    <?php if ($puedeVerServicios): ?>
                        <a href="<?= base_url('admin/servicios') ?>" class="sidebar-link <?= url_is('admin/servicios*') ? 'active' : '' ?>">
                            <i class="bi bi-tools"></i>
                            <span>Servicios Técnicos</span>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if (in_array($userRol, ['Administrador', 'Vendedor'], true)): ?>
                    <div class="nav-section-title">Comercial</div>
                    <a href="<?= base_url('admin/caja') ?>" class="sidebar-link <?= url_is('admin/caja*') ? 'active' : '' ?>">
                        <i class="bi bi-cash-stack"></i>
                        <span>Caja y cobros</span>
                    </a>
                    <a href="<?= base_url('admin/clientes') ?>" class="sidebar-link <?= url_is('admin/personas*') ? 'active' : '' ?>">
                        <i class="bi bi-people"></i>
                        <span>Clientes</span>
                    </a>
                    <a href="<?= base_url('admin/ventas') ?>" class="sidebar-link <?= url_is('admin/ventas*') ? 'active' : '' ?>">
                        <i class="bi bi-percent"></i>
                        <span>Ventas</span>
                    </a>
                    <a href="<?= base_url('admin/pedidos') ?>" class="sidebar-link <?= url_is('admin/pedidos*') ? 'active' : '' ?>">
                        <i class="bi bi-bag-check"></i>
                        <span>Pedidos</span>
                    </a>
                    <a href="<?= base_url('admin/cotizaciones') ?>" class="sidebar-link <?= url_is('admin/cotizaciones*') ? 'active' : '' ?>">
                        <i class="bi bi-file-earmark-text"></i>
                        <span>Cotizaciones</span>
                    </a>
                <?php endif; ?>

                <?php if (in_array($userRol, ['Administrador', 'Operador'], true)): ?>
                    <div class="nav-section-title">Compras</div>
                    <a href="<?= base_url('admin/proveedores') ?>" class="sidebar-link <?= url_is('admin/proveedores*') ? 'active' : '' ?>">
                        <i class="bi bi-truck"></i>
                        <span>Proveedores</span>
                    </a>
                    <a href="<?= base_url('admin/compras') ?>" class="sidebar-link <?= url_is('admin/compras*') ? 'active' : '' ?>">
                        <i class="bi bi-cart-check"></i>
                        <span>Compras</span>
                    </a>
                    <?php if ($userRol === 'Operador'): ?> <a href="<?= base_url('admin/cotizaciones') ?>" class="sidebar-link <?= url_is('admin/cotizaciones*') ? 'active' : '' ?>">
                            <i class="bi bi-file-earmark-text"></i>
                            <span>Cotizaciones</span>
                        </a><?php endif; ?>
                <?php endif; ?>

                <?php if ($userRol === 'Administrador'): ?>
                    <div class="nav-section-title">Seguridad</div>
                    <a href="<?= base_url('admin/tecnicos') ?>" class="sidebar-link <?= url_is('admin/tecnicos*') ? 'active' : '' ?>">
                        <i class="bi bi-person-workspace"></i>
                        <span>Técnicos</span>
                    </a>
                    <a href="<?= base_url('admin/usuarios') ?>" class="sidebar-link <?= url_is('admin/usuarios*') ? 'active' : '' ?>">
                        <i class="bi bi-person-fill"></i>
                        <span>Usuarios</span>
                    </a>
                <?php endif; ?>
            </div>
        </nav>

        <div id="main-content" class="w-100">
            <header class="topbar">
                <div class="d-flex align-items-center gap-3">
                    <button class="btn btn-sm btn-outline-secondary d-lg-none" id="sidebarToggle" type="button">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                    <span class="text-muted small fw-medium">Panel de Administración</span>
                </div>

                <div class="d-flex align-items-center gap-3">
                    <?php if (session()->get('idusuario')): ?>
                        <div class="dropdown" id="notificationDropdown" data-url-resumen="<?= base_url('admin/notificaciones/resumen') ?>">
                            <button class="btn btn-outline-secondary position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notificaciones">
                                <i class="bi bi-bell" aria-hidden="true"></i>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?= $resumenNotificaciones['no_leidas'] > 0 ? '' : 'd-none' ?>" id="notificationCount">
                                    <?= (int) $resumenNotificaciones['no_leidas'] ?>
                                </span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end shadow p-2" style="width: 360px; max-width: calc(100vw - 2rem);">
                                <div class="dropdown-header d-flex justify-content-between align-items-center">
                                    <span>Notificaciones</span>
                                    <span class="small text-muted">Recientes</span>
                                </div>
                                <div id="notificationError" class="alert alert-warning small d-none mb-2" role="status" aria-live="polite">
                                    No se pudieron actualizar las notificaciones.
                                </div>
                                <div id="notificationList" class="px-1" style="max-height: 65vh; overflow-y: auto;">
                                    <?= view('partials/notificaciones', $resumenNotificaciones) ?>
                                </div>
                            </div>
                        </div>
                        <div class="dropdown user-menu">
                            <button class="user-menu-trigger" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Abrir menú de usuario">
                                <span class="user-menu-avatar" aria-hidden="true"><i class="bi bi-person-fill"></i></span>
                                <span class="user-menu-copy">
                                    <span class="user-menu-name"><?= esc($userName) ?></span>
                                    <span class="user-menu-role"><?= esc($userRol) ?></span>
                                </span>
                                <i class="bi bi-chevron-down user-menu-chevron" aria-hidden="true"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end user-menu-dropdown">
                                <li class="user-menu-details">
                                    <span class="user-menu-details-avatar" aria-hidden="true"><i class="bi bi-person-fill"></i></span>
                                    <span class="user-menu-details-copy">
                                        <span class="user-menu-details-name"><?= esc($userName) ?></span>
                                        <span class="user-menu-email"><?= esc($userEmail) ?></span>
                                    </span>
                                </li>
                                <li>
                                    <form action="<?= base_url('admin/logout') ?>" method="post">
                                        <?= csrf_field() ?>
                                        <button class="dropdown-item user-menu-logout" type="submit">
                                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                                            <span>Cerrar sesión</span>
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </header>

            <main class="content-area position-relative">
                <div aria-live="polite" aria-atomic="true" class="position-fixed top-0 end-0 p-3" style="z-index: 1080;">
                    <?php if (session()->getFlashdata('mensaje') || session()->getFlashdata('success')): ?>
                        <div class="alert alert-success alert-dismissible fade show shadow-lg border-0 text-white bg-success mb-2" role="alert" data-auto-dismiss="true" style="min-width: 280px;">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-check-circle-fill fs-5 me-2"></i>
                                <div><?= esc((string) (session()->getFlashdata('mensaje') ?? session()->getFlashdata('success'))) ?></div>
                            </div>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <?php if (session()->getFlashdata('error')): ?>
                        <div class="alert alert-danger alert-dismissible fade show shadow-lg border-0 text-white bg-danger mb-2" role="alert" data-auto-dismiss="true" style="min-width: 280px;">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-exclamation-triangle-fill fs-5 me-2"></i>
                                <div><?= esc((string) session()->getFlashdata('error')) ?></div>
                            </div>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                </div>

                <?= $this->renderSection('contenido') ?>
            </main>

            <footer class="bg-white border-top py-3 px-4 text-center text-muted small mt-auto">
                <span>&copy; <?= date('Y') ?> Delafiber - Sistema de Ventas - Todos los derechos reservados.</span>
            </footer>
        </div>
    </div>
    <?= $this->renderSection('modales') ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script {csp-script-nonce}>
        const toggleBtn = document.getElementById('sidebarToggle');
        const sidebar = document.getElementById('sidebar');
        if (toggleBtn && sidebar) {
            toggleBtn.addEventListener('click', () => {
                sidebar.classList.toggle('show');
            });
        }

        document.addEventListener("DOMContentLoaded", function() {
            setTimeout(function() {
                let alerts = document.querySelectorAll('.alert[data-auto-dismiss]');
                alerts.forEach(function(alert) {
                    alert.classList.remove('show');
                    alert.classList.add('fade');
                    setTimeout(() => alert.remove(), 300);
                });
            }, 3000);
        });
    </script>
    <?php if ($userId > 0): ?>
        <script src="<?= base_url('js/notificaciones.js') ?>?v=<?= filemtime(FCPATH . 'js/notificaciones.js') ?>"></script>
    <?php endif; ?>
    <?= $this->renderSection('scripts') ?>
</body>

</html>