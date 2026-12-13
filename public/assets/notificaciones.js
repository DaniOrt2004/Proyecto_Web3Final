(function () {
    "use strict";

    if (window.lcNotificacionesInicializadas) return;
    window.lcNotificacionesInicializadas = true;

    const urlsPermitidas = new Set([
        "/panel/abogado",
        "/panel/cliente"
    ]);

    function urlPermitida(valor) {
        try {
            const url = new URL(valor, window.location.origin);
            return url.origin === window.location.origin && urlsPermitidas.has(url.pathname);
        } catch (_) {
            return false;
        }
    }

    function mostrarMensaje(lista, mensaje) {
        const texto = document.createElement("div");
        texto.className = "lc-notification-empty";
        texto.textContent = mensaje;
        lista.replaceChildren(texto);
    }

    async function cargarAvisos(contenedor) {

        if (contenedor.dataset.cargando === "1") return;
        contenedor.dataset.cargando = "1";

        const contador = contenedor.querySelector(
            ".lc-notification-count"
        );

        const lista = contenedor.querySelector(
            ".lc-notification-list"
        );

        try {
            const respuesta = await fetch(
                "/api/notificaciones",
                {
                    credentials: "same-origin",
                    cache: "no-store",
                    headers: {"Accept": "application/json"}
                }
            );

            if (!respuesta.ok) {
                throw new Error("Consulta no disponible");
            }

            const datos = await respuesta.json();

            if (!Array.isArray(datos.notificaciones)) {
                throw new Error("Respuesta no valida");
            }

            const avisos = datos.notificaciones;

            contador.textContent = String(avisos.length);
            contador.hidden = avisos.length === 0;

            lista.replaceChildren();

            if (avisos.length === 0) {
                mostrarMensaje(lista, "No tienes avisos disponibles.");
                return;
            }

            avisos.forEach(aviso => {

                const urlValida = urlPermitida(aviso.url);

                const elemento = document.createElement(
                    urlValida ? "a" : "div"
                );

                elemento.className = "lc-notification-item";

                if (urlValida) {
                    elemento.href = new URL(aviso.url, window.location.origin).href;
                }

                elemento.textContent =
                    typeof aviso.mensaje === "string"
                    ? aviso.mensaje
                    : "Aviso del sistema";

                lista.appendChild(elemento);
            });

        } catch (error) {

            contador.hidden = true;

            mostrarMensaje(
                lista,
                "No fue posible consultar las notificaciones."
            );

        } finally {
            delete contenedor.dataset.cargando;
        }
    }

    function cerrarPanel(contenedor) {

        const panel = contenedor.querySelector(
            ".lc-notification-panel"
        );

        const boton = contenedor.querySelector(".lc-bell");

        panel.hidden = true;
        boton.setAttribute("aria-expanded", "false");
    }

    function inicializar() {

        document.querySelectorAll(".lc-notifications")
            .forEach(contenedor => {

                if (contenedor.dataset.inicializado === "1") return;

                contenedor.dataset.inicializado = "1";

                const boton = contenedor.querySelector(".lc-bell");
                const panel = contenedor.querySelector(
                    ".lc-notification-panel"
                );

                boton.addEventListener("click", () => {

                    panel.hidden = !panel.hidden;

                    boton.setAttribute(
                        "aria-expanded",
                        String(!panel.hidden)
                    );

                    if (!panel.hidden) {
                        cargarAvisos(contenedor);
                    }
                });

                cargarAvisos(contenedor);
            });
    }

    document.addEventListener("click", evento => {

        document.querySelectorAll(".lc-notifications")
            .forEach(contenedor => {

                if (!contenedor.contains(evento.target)) {
                    cerrarPanel(contenedor);
                }
            });
    });

    document.addEventListener("keydown", evento => {

        if (evento.key !== "Escape") return;

        document.querySelectorAll(".lc-notifications")
            .forEach(contenedor => {

                const panel = contenedor.querySelector(
                    ".lc-notification-panel"
                );

                if (!panel.hidden) {
                    cerrarPanel(contenedor);
                    contenedor.querySelector(".lc-bell").focus();
                }
            });
    });

    function iniciar() {

        inicializar();

        const observador = new MutationObserver(inicializar);

        observador.observe(document.body, {
            childList: true,
            subtree: true
        });

        setInterval(() => {

            if (document.hidden) return;

            document.querySelectorAll(".lc-notifications")
                .forEach(cargarAvisos);

        }, 60000);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", iniciar);
    } else {
        iniciar();
    }

})();
