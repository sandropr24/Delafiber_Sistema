(() => {
    function dialogoAlternativo({ titulo, texto, confirmar, textoConfirmar, textoCancelar, didClose }) {
        if (!window.bootstrap?.Modal) {
            const aviso = document.createElement('div');
            aviso.className = 'alert alert-danger position-fixed top-0 start-50 translate-middle-x m-3 shadow';
            aviso.setAttribute('role', 'alert');
            aviso.textContent = `${titulo}: ${texto}`;
            document.body.appendChild(aviso);
            window.setTimeout(() => aviso.remove(), 10000);
            return Promise.resolve(false);
        }

        const modal = document.createElement('div');
        modal.className = 'modal fade';
        modal.tabIndex = -1;
        modal.setAttribute('aria-hidden', 'true');
        modal.innerHTML = `
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow rounded-4">
                    <div class="modal-header">
                        <h2 class="modal-title h5"></h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body"></div>
                    <div class="modal-footer"></div>
                </div>
            </div>`;
        modal.querySelector('.modal-title').textContent = titulo;
        modal.querySelector('.modal-body').textContent = texto;

        const footer = modal.querySelector('.modal-footer');
        if (confirmar) {
            const cancelar = document.createElement('button');
            cancelar.type = 'button';
            cancelar.className = 'btn btn-light border';
            cancelar.dataset.bsDismiss = 'modal';
            cancelar.textContent = textoCancelar;
            footer.appendChild(cancelar);
        }
        const aceptar = document.createElement('button');
        aceptar.type = 'button';
        aceptar.className = `btn ${confirmar ? 'btn-primary' : 'btn-secondary'}`;
        aceptar.dataset.bsDismiss = 'modal';
        aceptar.textContent = confirmar ? textoConfirmar : 'Cerrar';
        footer.appendChild(aceptar);

        return new Promise((resolve) => {
            let aceptado = false;
            const instancia = new window.bootstrap.Modal(modal);
            aceptar.addEventListener('click', () => { aceptado = confirmar; });
            modal.addEventListener('hidden.bs.modal', () => {
                instancia.dispose();
                modal.remove();
                didClose?.();
                resolve(aceptado);
            }, { once: true });
            document.body.appendChild(modal);
            instancia.show();
        });
    }

    async function confirmar(texto, opciones = {}) {
        const titulo = opciones.title || 'Confirmar acción';
        if (window.Swal) {
            const resultado = await window.Swal.fire({
                title: titulo,
                text: texto,
                icon: opciones.icon || 'question',
                showCancelButton: true,
                confirmButtonText: opciones.confirmButtonText || 'Confirmar',
                cancelButtonText: opciones.cancelButtonText || 'Cancelar',
                confirmButtonColor: opciones.confirmButtonColor || '#32005a',
                didClose: opciones.didClose,
            });
            return resultado.isConfirmed;
        }
        return dialogoAlternativo({
            titulo,
            texto,
            confirmar: true,
            textoConfirmar: opciones.confirmButtonText || 'Confirmar',
            textoCancelar: opciones.cancelButtonText || 'Cancelar',
            didClose: opciones.didClose,
        });
    }

    async function alertar(texto, opciones = {}) {
        const titulo = opciones.title || 'Aviso';
        if (window.Swal) {
            return window.Swal.fire({
                title: titulo,
                text: texto,
                icon: opciones.icon || 'info',
                confirmButtonText: opciones.confirmButtonText || 'Entendido',
                confirmButtonColor: opciones.confirmButtonColor || '#32005a',
            });
        }
        return dialogoAlternativo({ titulo, texto, confirmar: false, didClose: opciones.didClose });
    }

    document.addEventListener('click', async (evento) => {
        const enlace = evento.target instanceof Element
            ? evento.target.closest('a[data-confirmacion-global]')
            : null;
        if (!enlace) return;
        evento.preventDefault();
        if (await confirmar(enlace.dataset.confirmacionGlobal)) {
            window.location.assign(enlace.href);
        }
    });

    document.addEventListener('submit', async (evento) => {
        const formulario = evento.target;
        const boton = evento.submitter;
        if (!(formulario instanceof HTMLFormElement) || !boton?.dataset.confirmacionGlobal) return;
        if (formulario.dataset.confirmadoGlobal === '1') {
            delete formulario.dataset.confirmadoGlobal;
            return;
        }
        evento.preventDefault();
        if (formulario.dataset.confirmandoGlobal === '1') return;
        formulario.dataset.confirmandoGlobal = '1';

        const aceptado = await confirmar(boton.dataset.confirmacionGlobal);
        delete formulario.dataset.confirmandoGlobal;
        if (!aceptado) return;

        formulario.dataset.confirmadoGlobal = '1';
        formulario.requestSubmit(boton);
    });

    window.AppDialogs = Object.freeze({ alert: alertar, confirm: confirmar });
})();
