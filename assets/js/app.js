(function () {
    "use strict";

    var raiz = document.documentElement;

    function leer(clave) {
        try { return localStorage.getItem(clave); } catch (e) { return null; }
    }

    function guardar(clave, valor) {
        try { localStorage.setItem(clave, valor); } catch (e) {}
    }

    function todos(selector, contexto) {
        return Array.prototype.slice.call((contexto || document).querySelectorAll(selector));
    }

    
    var colorTema = { oscuro: "#0b1626", claro: "#eef2f8" };

    function aplicarTema(tema) {
        raiz.dataset.tema = tema;
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) { meta.content = colorTema[tema]; }
        todos("[data-alternar-tema]").forEach(function (boton) {
            boton.setAttribute("aria-label", tema === "oscuro" ? "Cambiar a modo claro" : "Cambiar a modo oscuro");
        });
    }

    aplicarTema(raiz.dataset.tema === "claro" ? "claro" : "oscuro");

    todos("[data-alternar-tema]").forEach(function (boton) {
        boton.addEventListener("click", function () {
            var siguiente = raiz.dataset.tema === "claro" ? "oscuro" : "claro";
            aplicarTema(siguiente);
            guardar("pc-tema", siguiente);
        });
    });

    
    function aplicarNotas(estado) {
        raiz.dataset.notas = estado;
        todos("[data-alternar-notas]").forEach(function (boton) {
            boton.setAttribute("aria-checked", estado === "on" ? "true" : "false");
        });
        if (estado === "off") { cerrarNotas(); }
    }

    todos("[data-alternar-notas]").forEach(function (boton) {
        boton.addEventListener("click", function () {
            var siguiente = raiz.dataset.notas === "off" ? "on" : "off";
            aplicarNotas(siguiente);
            guardar("pc-notas", siguiente);
        });
    });

    
    function cerrarNotas(excepto) {
        todos("[data-nota]").forEach(function (nota) {
            if (nota === excepto) { return; }
            var boton = nota.querySelector(".nota__boton");
            var panel = nota.querySelector(".nota__panel");
            if (panel && !panel.hidden) {
                panel.hidden = true;
                boton.setAttribute("aria-expanded", "false");
            }
        });
    }

    todos("[data-nota]").forEach(function (nota) {
        var boton = nota.querySelector(".nota__boton");
        var panel = nota.querySelector(".nota__panel");

        boton.addEventListener("click", function () {
            var abrir = panel.hidden;
            cerrarNotas(nota);
            panel.hidden = !abrir;
            boton.setAttribute("aria-expanded", abrir ? "true" : "false");

            if (abrir) {
                panel.removeAttribute("data-alinear");
                var caja = panel.getBoundingClientRect();
                if (caja.right > window.innerWidth - 12) { panel.setAttribute("data-alinear", "fin"); }
            }
        });
    });

    
    var barra = document.getElementById("barra-lateral");
    var velo = document.querySelector(".velo");
    var abrirMenu = document.querySelector("[data-abrir-menu]");
    var consulta = window.matchMedia("(min-width: 1024px)");

    function menuMovil(abrir) {
        if (!barra) { return; }
        if (abrir) { barra.setAttribute("data-abierta", ""); } else { barra.removeAttribute("data-abierta"); }
        if (velo) { velo.hidden = !abrir; }
        if (abrirMenu) {
            abrirMenu.setAttribute("aria-expanded", abrir ? "true" : "false");
            abrirMenu.setAttribute("aria-label", abrir ? "Cerrar menú" : "Abrir menú");
        }
        if (abrir) {
            var primero = barra.querySelector(".nav__enlace");
            if (primero) { primero.focus(); }
        } else if (abrirMenu && document.activeElement && barra.contains(document.activeElement)) {
            abrirMenu.focus();
        }
    }

    if (abrirMenu) {
        abrirMenu.addEventListener("click", function () { menuMovil(!barra.hasAttribute("data-abierta")); });
    }
    if (velo) { velo.addEventListener("click", function () { menuMovil(false); }); }
    if (consulta.addEventListener) {
        consulta.addEventListener("change", function (e) { if (e.matches) { menuMovil(false); } });
    }

    var compactar = document.querySelector("[data-alternar-nav]");

    function aplicarNav(estado) {
        raiz.dataset.nav = estado;
        if (compactar) {
            var compacto = estado === "compacto";
            compactar.setAttribute("aria-pressed", compacto ? "true" : "false");
            compactar.setAttribute("aria-label", compacto ? "Expandir menú" : "Contraer menú");
        }
    }

    aplicarNav(raiz.dataset.nav === "compacto" ? "compacto" : "completo");

    if (compactar) {
        compactar.addEventListener("click", function () {
            var siguiente = raiz.dataset.nav === "compacto" ? "completo" : "compacto";
            aplicarNav(siguiente);
            guardar("pc-nav", siguiente);
        });
    }

    
    function cerrarMenus(excepto) {
        todos("[data-menu]").forEach(function (menu) {
            if (menu === excepto) { return; }
            var boton = menu.querySelector("[data-menu-boton]");
            var panel = menu.querySelector("[data-menu-panel]");
            if (panel && !panel.hidden) {
                panel.hidden = true;
                boton.setAttribute("aria-expanded", "false");
            }
        });
    }

    todos("[data-menu]").forEach(function (menu) {
        var boton = menu.querySelector("[data-menu-boton]");
        var panel = menu.querySelector("[data-menu-panel]");
        var items = function () { return todos('[role="menuitem"]', panel); };

        boton.addEventListener("click", function () {
            var abrir = panel.hidden;
            cerrarMenus(menu);
            panel.hidden = !abrir;
            boton.setAttribute("aria-expanded", abrir ? "true" : "false");
            if (abrir) { var lista = items(); if (lista.length) { lista[0].focus(); } }
        });

        panel.addEventListener("keydown", function (e) {
            var lista = items();
            var indice = lista.indexOf(document.activeElement);
            if (e.key === "ArrowDown") { e.preventDefault(); lista[(indice + 1) % lista.length].focus(); }
            if (e.key === "ArrowUp") { e.preventDefault(); lista[(indice - 1 + lista.length) % lista.length].focus(); }
            if (e.key === "Home") { e.preventDefault(); lista[0].focus(); }
            if (e.key === "End") { e.preventDefault(); lista[lista.length - 1].focus(); }
        });
    });

    document.addEventListener("click", function (e) {
        if (!e.target.closest("[data-menu]")) { cerrarMenus(); }
        if (!e.target.closest("[data-nota]")) { cerrarNotas(); }
    });

    document.addEventListener("keydown", function (e) {
        if (e.key !== "Escape") { return; }
        var menuAbierto = todos("[data-menu-panel]").filter(function (p) { return !p.hidden; })[0];
        var notaAbierta = todos(".nota__panel").filter(function (p) { return !p.hidden; })[0];
        if (menuAbierto) {
            var disparador = menuAbierto.parentNode.querySelector("[data-menu-boton]");
            cerrarMenus();
            disparador.focus();
        } else if (notaAbierta) {
            var botonNota = notaAbierta.parentNode.querySelector(".nota__boton");
            cerrarNotas();
            botonNota.focus();
        } else if (barra && barra.hasAttribute("data-abierta")) {
            menuMovil(false);
        }
    });

    
    todos("[data-abrir-modal]").forEach(function (boton) {
        boton.addEventListener("click", function () {
            var modal = document.getElementById(boton.getAttribute("data-abrir-modal"));
            cerrarMenus();
            if (modal && typeof modal.showModal === "function") {
                modal.showModal();
                var campo = modal.querySelector("input");
                if (campo) { campo.focus(); }
            }
        });
    });

    todos("dialog").forEach(function (modal) {
        modal.addEventListener("click", function (e) { if (e.target === modal) { modal.close(); } });
        todos("[data-cerrar-modal]", modal).forEach(function (boton) {
            boton.addEventListener("click", function () { modal.close(); });
        });
    });

    
    var buscador = document.querySelector("[data-buscar-mapa]");

    if (buscador) {
        buscador.addEventListener("input", function () {
            var termino = buscador.value.trim().toLowerCase();
            var visibles = 0;

            todos("[data-mapa-grupo]").forEach(function (grupo) {
                var coincidencias = 0;
                todos("[data-mapa-item]", grupo).forEach(function (item) {
                    var coincide = termino === "" || item.textContent.toLowerCase().indexOf(termino) !== -1;
                    item.hidden = !coincide;
                    if (coincide) { coincidencias++; }
                });
                grupo.hidden = coincidencias === 0;
                visibles += coincidencias;
            });

            var vacio = document.querySelector("[data-mapa-vacio]");
            if (vacio) { vacio.hidden = visibles !== 0; }
        });
    }

    
    document.addEventListener("click", function (e) {
        var cerrar = e.target.closest("[data-cerrar-alerta]");
        if (cerrar) { cerrar.closest(".alerta").remove(); }
    });

    
    todos("form").forEach(function (formulario) {
        formulario.addEventListener("submit", function (e) {
            if (formulario.dataset.enviando === "1") { e.preventDefault(); return; }
            formulario.dataset.enviando = "1";
            var boton = e.submitter || formulario.querySelector('button[type="submit"]');
            if (boton) { boton.classList.add("is-cargando"); }
            formulario.setAttribute("aria-busy", "true");
        });
    });

    window.addEventListener("pageshow", function () {
        todos("form[data-enviando]").forEach(function (formulario) {
            delete formulario.dataset.enviando;
            formulario.removeAttribute("aria-busy");
            todos(".is-cargando", formulario).forEach(function (b) { b.classList.remove("is-cargando"); });
        });
    });

    
    todos("[data-ver-clave]").forEach(function (boton) {
        boton.addEventListener("click", function () {
            var campo = document.getElementById(boton.getAttribute("data-ver-clave"));
            var visible = campo.type === "text";
            campo.type = visible ? "password" : "text";
            boton.textContent = visible ? "Mostrar" : "Ocultar";
            boton.setAttribute("aria-pressed", visible ? "false" : "true");
        });
    });

    
    todos("[data-filtros]").forEach(function (grupo) {
        var botones = todos("[data-filtro]", grupo);
        var filas = todos("[data-categoria]");
        var contador = document.querySelector("[data-filtro-contador]");

        botones.forEach(function (boton) {
            boton.addEventListener("click", function () {
                var valor = boton.getAttribute("data-filtro");
                botones.forEach(function (b) { b.setAttribute("aria-pressed", b === boton ? "true" : "false"); });
                var visibles = 0;
                filas.forEach(function (fila) {
                    var coincide = valor === "" || fila.getAttribute("data-categoria") === valor;
                    fila.hidden = !coincide;
                    if (coincide) { visibles++; }
                });
                if (contador) { contador.textContent = visibles + (visibles === 1 ? " curso" : " cursos"); }
            });
        });
    });

    
    var tipoPregunta = document.querySelector("[data-tipo-pregunta]");
    var opcionesPregunta = document.querySelector("[data-opciones-pregunta]");

    if (tipoPregunta && opcionesPregunta) {
        var alternarOpciones = function () { opcionesPregunta.hidden = tipoPregunta.value === "respuesta_corta"; };
        tipoPregunta.addEventListener("change", alternarOpciones);
        alternarOpciones();
    }
})();
