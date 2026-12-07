<?php if (empty($notificaciones)): ?>
    <div class="text-center text-muted small py-4">No tienes notificaciones.</div>
<?php else: ?>
    <?php foreach ($notificaciones as $notificacion): ?>
        <?php
        $estilo = match ($notificacion['tipo']) {
            \App\Services\NotificationService::TYPE_TRANSFER_PENDING => ['box-arrow-in-down', 'text-primary'],
            \App\Services\NotificationService::TYPE_TRANSFER_RECEIVED => ['check-circle', 'text-success'],
            \App\Services\NotificationService::TYPE_SERVICE_ASSIGNED,
            \App\Services\NotificationService::TYPE_SERVICE_STATUS,
            \App\Services\NotificationService::TYPE_SERVICE_DELAYED => ['tools', 'text-info'],
            \App\Services\NotificationService::TYPE_WEB_ORDER => ['bag-check', 'text-primary'],
            \App\Services\NotificationService::TYPE_DELIVERY_TODAY => ['truck', 'text-primary'],
            \App\Services\NotificationService::TYPE_QUOTE_EXPIRING,
            \App\Services\NotificationService::TYPE_QUOTE_ACCEPTED => ['file-earmark-text', 'text-warning'],
            \App\Services\NotificationService::TYPE_CASH_DISCREPANCY,
            \App\Services\NotificationService::TYPE_SALE_VOIDED,
            \App\Services\NotificationService::TYPE_REFUND_EXECUTED => ['exclamation-triangle', 'text-danger'],
            \App\Services\NotificationService::TYPE_WARRANTY_RECEIVED => ['shield-check', 'text-warning'],
            default => ['bell', 'text-secondary'],
        };
        ?>
        <div class="border-bottom py-2 px-1 <?= (int) $notificacion['leida'] === 0 ? 'bg-light' : '' ?>">
            <div class="d-flex align-items-start gap-2">
                <i class="bi bi-<?= esc($estilo[0]) ?> <?= esc($estilo[1]) ?> mt-1" aria-hidden="true"></i>
                <div class="flex-grow-1 min-width-0">
                    <div class="small fw-semibold"><?= esc($notificacion['titulo']) ?></div>
                    <div class="small text-muted"><?= esc($notificacion['mensaje']) ?></div>
                    <div class="small text-muted mt-1"><?= esc(date('d/m/Y H:i', strtotime($notificacion['created_at']))) ?></div>
                    <?php if (
                        $notificacion['tipo'] === \App\Services\NotificationService::TYPE_TRANSFER_PENDING
                        && $notificacion['estado_transferencia'] === 'PENDIENTE'
                    ): ?>
                        <form method="post" action="<?= base_url('admin/kardex/confirmar-recepcion/' . (int) $notificacion['idtransferencia']) ?>" class="mt-2">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-success w-100">
                                <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Confirmar recepción
                            </button>
                        </form>
                        <a class="small d-inline-block mt-1" href="<?= base_url('admin/kardex') ?>">Ver Kardex</a>
                    <?php elseif ((int) $notificacion['leida'] === 0): ?>
                        <form method="post" action="<?= base_url('admin/notificaciones/abrir/' . (int) $notificacion['idnotificacion']) ?>" class="mt-2">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-outline-primary">Ver</button>
                        </form>
                    <?php else: ?>
                        <a class="small d-inline-block mt-2" href="<?= base_url(esc($notificacion['url'], 'attr')) ?>">Ver</a>
                    <?php endif; ?>
                </div>
                <?php if ((int) $notificacion['leida'] === 0): ?>
                    <span class="badge rounded-pill bg-primary">Nueva</span>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
