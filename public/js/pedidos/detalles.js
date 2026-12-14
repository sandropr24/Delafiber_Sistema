document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.pedido-confirmar').forEach(form => {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (form.dataset.enviando) return;
            form.dataset.enviando = 'confirmando';
            const confirmado = await window.AppDialogs.confirm(form.dataset.confirmacion, {
                title: 'Confirmar operación',
                confirmButtonText: 'Continuar',
                cancelButtonText: 'Volver',
            });
            if (!confirmado) { delete form.dataset.enviando; return; }
            form.dataset.enviando = 'enviando';
            form.querySelector('button[type="submit"]').disabled = true;
            form.submit();
        });
    });
    window.addEventListener('pageshow', () => document.querySelectorAll('.pedido-confirmar').forEach(form => {
        delete form.dataset.enviando;
        form.querySelector('button[type="submit"]').disabled = false;
    }));
});
