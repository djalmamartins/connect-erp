// JQUERY INIT

window.StudioModal = {
    get(target) {
        const element = typeof target === "string" ? document.querySelector(target) : target;
        if (!element) return null;
        return {
            open() {
                element.classList.add("is-open");
                element.setAttribute("aria-hidden", "false");
                document.body.classList.add("studio-modal-open");
                element.querySelector("input:not([type=hidden]),select,textarea,button")?.focus();
            },
            close() {
                element.classList.remove("is-open");
                element.setAttribute("aria-hidden", "true");
                if (!document.querySelector(".studio-modal.is-open")) document.body.classList.remove("studio-modal-open");
            }
        };
    }
};

document.addEventListener("click", function (event) {
    const opener = event.target.closest("[data-studio-modal-open]");
    if (opener) {
        event.preventDefault();
        window.StudioModal.get(opener.dataset.studioModalOpen)?.open();
        return;
    }
    const closer = event.target.closest("[data-studio-modal-close]");
    if (closer) window.StudioModal.get(closer.closest(".studio-modal"))?.close();
    if (event.target.classList.contains("studio-modal")) window.StudioModal.get(event.target)?.close();
});

document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") window.StudioModal.get(document.querySelector(".studio-modal.is-open"))?.close();
});

$(function () {
    var ajaxResponseBaseTime = 3;
    var ajaxResponseRequestError = "<div class='message error icon-warning' data-notice>Desculpe mas não foi possível processar sua requisição...</div>";

    // MOBILE MENU

    $(".mobile_menu").click(function (e) {
        e.preventDefault();

        var menu = $(".dash_sidebar");
        menu.animate({right: 0}, 200, function (e) {
            $("body").css("overflow", "hidden");
        });

        menu.one("mouseleave", function () {
            $(this).animate({right: '-260'}, 200, function (e) {
                $("body").css("overflow", "auto");
            });
        });
    });

    //DATA SET

    $("[data-post]").click(function (e) {
        e.preventDefault();

        var clicked = $(this);
        var data = clicked.data();
        var load = $(".ajax_load");

        // Pergunta na modal do sistema (ADR 0320); data-confirm-undo="sim|nao" diz se dá para desfazer.
        if (data.confirm && !clicked.data("cnConfirmed")) {
            ConnectDialog.ask(this, "data-confirm", $.trim(clicked.text()) || "Confirmar").then(function (yes) {
                if (!yes) return;
                clicked.data("cnConfirmed", true);
                clicked.trigger("click");
            });
            return;
        }
        clicked.removeData("cnConfirmed");
        delete data.cnConfirmed;

        $.ajax({
            url: data.post,
            type: "POST",
            data: data,
            dataType: "json",
            beforeSend: function () {
                load.fadeIn(200).css("display", "flex");
            },
            success: function (response) {
                //redirect
                if (response.redirect) {
                    window.location.href = response.redirect;
                } else {
                    load.fadeOut(200);
                }

                //reload
                if (response.reload) {
                    window.location.reload();
                } else {
                    load.fadeOut(200);
                }

                //message
                if (response.message) {
                    ajaxMessage(response.message, ajaxResponseBaseTime);
                }
            },
            error: function () {
                ajaxMessage(ajaxResponseRequestError, 5);
                load.fadeOut();
            }
        });
    });

    //FORMS

    $("form:not('.ajax_off')").submit(function (e) {
        e.preventDefault();

        var form = $(this);
        var load = $(".ajax_load");
        var submitter = e.originalEvent && e.originalEvent.submitter;
        var submitterData = {};
        if (submitter && submitter.name) {
            submitterData[submitter.name] = submitter.value;
        }

        form.ajaxSubmit({
            url: form.attr("action"),
            type: "POST",
            dataType: "json",
            data: submitterData,
            beforeSend: function () {
                load.fadeIn(200).css("display", "flex");
            },
            uploadProgress: function (event, position, total, completed) {
                // Barra de cada arquivo no componente padrão de envio (ADR 0628).
                if (window.ConnectUpload) {
                    window.ConnectUpload.formProgress(form[0], position, total);
                }
                var loaded = completed;
                var load_title = $(".ajax_load_box_title");
                load_title.text("Enviando (" + loaded + "%)");

                if (completed >= 100) {
                    load_title.text("Aguarde, carregando...");
                }
            },
            success: function (response) {
                if (window.ConnectUpload) {
                    if (response.redirect || response.reload) {
                        window.ConnectUpload.formDone(form[0], false);
                    } else if (response.message && /error|warning/.test(String(response.message))) {
                        window.ConnectUpload.formReady(form[0]);
                    } else {
                        window.ConnectUpload.formDone(form[0], true);
                    }
                }
                //redirect
                if (response.redirect) {
                    window.location.href = response.redirect;
                } else {
                    form.find("input[type='file']").val(null);
                    load.fadeOut(200);
                }

                //reload
                if (response.reload) {
                    window.location.reload();
                } else {
                    load.fadeOut(200);
                }

                //message
                if (response.message) {
                    ajaxMessage(response.message, ajaxResponseBaseTime);
                }
            },
            complete: function () {
                if (form.data("reset") === true) {
                    form.trigger("reset");
                }
            },
            error: function () {
                if (window.ConnectUpload) {
                    window.ConnectUpload.formFail(form[0], "Falha no envio. Confira a conexão.", function () { form.trigger("submit"); });
                }
                ajaxMessage(ajaxResponseRequestError, 5);
                load.fadeOut();
            }
        });
    });

    // AJAX RESPONSE

    function ajaxMessage(message, time) {
        var ajaxMessage = $(message);

        ajaxMessage.append("<div class='message_time'></div>");
        ajaxMessage.find(".message_time").animate({"width": "100%"}, time * 1000, function () {
            $(this).parents(".message").fadeOut(200);
        });

        $(".ajax_response").append(ajaxMessage);
        ajaxMessage.effect("bounce");
    }

    // AJAX RESPONSE MONITOR

    $(".ajax_response .message").each(function (e, m) {
        ajaxMessage(m, ajaxResponseBaseTime += 1);
    });

    // AJAX MESSAGE CLOSE ON CLICK

    $(".ajax_response").on("click", ".message", function (e) {
        $(this).effect("bounce").fadeOut(1);
    });

    // MAKS

    $(".mask-date").mask('00/00/0000');
    $(".mask-datetime").mask('00/00/0000 00:00');
    $(".mask-month").mask('00/0000', {reverse: true});
    $(".mask-doc").mask('000.000.000-00', {reverse: true});
    $(".mask-pj").mask('00.000.000/0000-00', {reverse: true});
    $(".mask-card").mask('0000  0000  0000  0000', {reverse: true});
    $(".mask-money").mask('000.000.000.000.000,00', {reverse: true, placeholder: "0,00"});
    $(".mask-cep").mask('00000-000', {reverse: true});
    $(".mask-phone").mask('00 0000-0000', {reverse: true});
    $(".mask-cell").mask('00 00000-0000', {reverse: true});
});

// Biblioteca de mídia reutilizável em capas, configurações e editores.
document.addEventListener("DOMContentLoaded", function () {
    const modal = document.getElementById("studio-library-picker");
    if (!modal) return;
    const grid = modal.querySelector("[data-library-grid]");
    const search = modal.querySelector("[data-library-search]");
    const count = modal.querySelector("[data-library-count]");
    const prev = modal.querySelector("[data-library-prev]");
    const next = modal.querySelector("[data-library-next]");
    const pageLabel = modal.querySelector("[data-library-page]");
    const perPage = 60;   // ADR 0821: a janela mostra 60 por vez, com Anterior e Próxima
    let page = 1;
    let images = [];
    let activeTrigger = null;
    let loaded = false;
    const close = function () { modal.classList.remove("open"); modal.setAttribute("aria-hidden", "true"); activeTrigger = null; };
    const choose = function (image) {
        if (!activeTrigger) return;
        if (activeTrigger.dataset.mediaEditor) {
            const editorId = activeTrigger.dataset.mediaEditor;
            // Moves Editor (ADR 0601): a imagem entra na posição do cursor, alinhada à esquerda.
            const html = '<figure data-align="left"><img src="' + image.url.replace(/"/g, '&quot;') + '" alt="' + image.name.replace(/"/g, '&quot;') + '"></figure><p><br></p>';
            window.MovesEditors?.insert(editorId, html);
        } else if (activeTrigger.dataset.mediaTarget) {
            const target = document.querySelector(activeTrigger.dataset.mediaTarget);
            if (target) { target.value = image.path; target.dispatchEvent(new Event("change", {bubbles: true})); }
            if (activeTrigger.dataset.mediaPreview) {
                const preview = document.querySelector(activeTrigger.dataset.mediaPreview);
                if (preview) { preview.src = image.url; preview.classList.remove("is-empty"); }
            }
        }
        close();
    };
    const render = function () {
        const term = (search.value || "").trim().toLowerCase();
        const filtered = images.filter(function (image) { return image.name.toLowerCase().includes(term); });
        const pages = Math.max(1, Math.ceil(filtered.length / perPage));
        page = Math.min(Math.max(1, page), pages);
        grid.innerHTML = "";
        grid.scrollTop = 0;
        filtered.slice((page - 1) * perPage, page * perPage).forEach(function (image) {
            const button = document.createElement("button");
            button.type = "button";
            button.title = image.name;
            const img = document.createElement("img"); img.src = image.url; img.alt = image.name; img.loading = "lazy";
            const span = document.createElement("span"); span.textContent = image.name;
            button.append(img, span); button.addEventListener("click", function () { choose(image); }); grid.appendChild(button);
        });
        if (!filtered.length) grid.innerHTML = "<p>Nenhuma imagem encontrada.</p>";
        count.textContent = filtered.length + " imagem(ns)";
        if (pageLabel) pageLabel.textContent = "Página " + page + " de " + pages;
        if (prev) prev.disabled = page <= 1;
        if (next) next.disabled = page >= pages;
    };
    document.addEventListener("click", function (event) {
        const trigger = event.target.closest("[data-media-picker]");
        if (!trigger) return;
        event.preventDefault(); activeTrigger = trigger; page = 1; modal.classList.add("open"); modal.setAttribute("aria-hidden", "false"); search.focus();
        if (loaded) { render(); return; }
        fetch(modal.dataset.libraryUrl, {headers: {"X-Requested-With": "XMLHttpRequest"}}).then(function (response) { if (!response.ok) throw new Error("library"); return response.json(); }).then(function (data) { images = data.images || []; loaded = true; render(); }).catch(function () { grid.innerHTML = "<p>Não foi possível carregar a biblioteca.</p>"; });
    });
    modal.querySelector("[data-library-close]")?.addEventListener("click", close);
    modal.addEventListener("click", function (event) { if (event.target === modal) close(); });
    search.addEventListener("input", function () { page = 1; render(); });
    prev?.addEventListener("click", function () { page--; render(); });
    next?.addEventListener("click", function () { page++; render(); });
    document.addEventListener("keydown", function (event) { if (event.key === "Escape" && modal.classList.contains("open")) close(); });
});

$(document).ready(function() {

    function limpa_formulário_cep() {
        // Limpa valores do formulário de cep.
        $("#rua").val("");
        $("#bairro").val("");
        $("#cidade").val("");
        $("#uf").val("");
        $("#ibge").val("");
    }

    //Quando o campo cep perde o foco.
    $("#cep").blur(function() {

        //Nova variável "cep" somente com dígitos.
        var cep = $(this).val().replace(/\D/g, '');

        //Verifica se campo cep possui valor informado.
        if (cep != "") {

            //Expressão regular para validar o CEP.
            var validacep = /^[0-9]{8}$/;

            //Valida o formato do CEP.
            if(validacep.test(cep)) {

                //Preenche os campos com "..." enquanto consulta webservice.
                $("#rua").val("...");
                $("#bairro").val("...");
                $("#cidade").val("...");
                $("#uf").val("...");
                $("#ibge").val("...");

                //Consulta o webservice viacep.com.br/
                $.getJSON("https://viacep.com.br/ws/"+ cep +"/json/?callback=?", function(dados) {

                    if (!("erro" in dados)) {
                        //Atualiza os campos com os valores da consulta.
                        $("#rua").val(dados.logradouro);
                        $("#bairro").val(dados.bairro);
                        $("#cidade").val(dados.localidade);
                        $("#uf").val(dados.uf);
                        $("#ibge").val(dados.ibge);
                    } //end if.
                    else {
                        //CEP pesquisado não foi encontrado.
                        limpa_formulário_cep();
                    }
                });
            } //end if.
            else {
                //cep é inválido.
                limpa_formulário_cep();
            }
        } //end if.
        else {
            //cep sem valor, limpa formulário.
            limpa_formulário_cep();
        }
    });
});

// MovesOS media library: attachment details modal
document.addEventListener("DOMContentLoaded", function () {
    var source = document.getElementById("studio-media-data");
    var modal = document.getElementById("studio-media-modal");
    if (!source || !modal) return;
    var media = JSON.parse(source.textContent || "[]");
    var preview = modal.querySelector(".studio-media-preview img");
    var title = modal.querySelector("#media-modal-title");
    var usage = modal.querySelector("#media-modal-use");
    var urlInput = modal.querySelector(".studio-media-url input");
    var original = modal.querySelector(".studio-media-actions>a");
    var pathInput = modal.querySelector('input[name="path"]');

    function closeMedia() {
        modal.classList.remove("open");
        modal.setAttribute("aria-hidden", "true");
        document.body.style.overflow = "";
    }
    document.querySelectorAll(".studio-media-open").forEach(function (button) {
        button.addEventListener("click", function () {
            var item = media[Number(button.dataset.mediaIndex)];
            if (!item) return;
            preview.src = item.url; preview.alt = item.name; title.textContent = item.name;
            usage.textContent = item.usage ? "Em uso: " + item.usage_labels.join(", ") : "Arquivo sem vínculos — pode ser excluído.";
            modal.querySelector('[data-field="mime"]').textContent = item.mime || "Não identificado";
            modal.querySelector('[data-field="size"]').textContent = new Intl.NumberFormat("pt-BR", {maximumFractionDigits: 2}).format(item.size / 1024) + " KB";
            modal.querySelector('[data-field="dimensions"]').textContent = item.width + " × " + item.height + " px";
            modal.querySelector('[data-field="extension"]').textContent = item.extension;
            modal.querySelector('[data-field="date"]').textContent = item.date;
            modal.querySelector('[data-field="path"]').textContent = item.path;
            urlInput.value = item.url; original.href = item.url; pathInput.value = item.path;
            modal.classList.add("open"); modal.setAttribute("aria-hidden", "false"); document.body.style.overflow = "hidden";
        });
    });
    modal.querySelector(".studio-media-close").addEventListener("click", closeMedia);
    modal.addEventListener("click", function (event) { if (event.target === modal) closeMedia(); });
    document.addEventListener("keydown", function (event) { if (event.key === "Escape") closeMedia(); });
    modal.querySelector("[data-copy-url]").addEventListener("click", function () {
        navigator.clipboard.writeText(urlInput.value).then(function () {
            var icon = modal.querySelector("[data-copy-url] ion-icon"); icon.setAttribute("name", "checkmark-outline");
            setTimeout(function () { icon.setAttribute("name", "copy-outline"); }, 1400);
        });
    });
});

/*
 * Padrão de campo (ADR 0629): os rótulos da mesma linha ficam com a mesma altura. Assim, quando um
 * rótulo quebra em duas linhas, os campos da linha continuam alinhados. O texto solto do <label>
 * ganha um <span class="studio-field-label"> para poder medir.
 */
(function () {
    var grids = document.querySelectorAll(".studio-fields-two, .studio-fields-three, .studio-grid, .studio-form-grid");
    if (!grids.length) return;
    var labelOf = function (field) {
        var el = field.matches("label") ? field : field.querySelector(":scope > label, :scope > .studio-label");
        if (!el) return null;
        if (el !== field) return el;
        var first = el.firstChild;
        if (first && first.nodeType === 3 && first.textContent.trim() !== "") {
            var span = document.createElement("span");
            span.className = "studio-field-label";
            el.insertBefore(span, first);
            span.appendChild(first);
            return span;
        }
        return el.querySelector(":scope > .studio-field-label");
    };
    var align = function (grid) {
        var rows = {};
        Array.prototype.forEach.call(grid.children, function (field) {
            var label = labelOf(field);
            if (!label) return;
            label.style.minHeight = "";
            if (!field.offsetParent) return;
            var top = Math.round(field.getBoundingClientRect().top);
            (rows[top] = rows[top] || []).push(label);
        });
        Object.keys(rows).forEach(function (top) {
            var row = rows[top];
            if (row.length < 2) return;
            var max = Math.max.apply(null, row.map(function (l) { return l.getBoundingClientRect().height; }));
            row.forEach(function (l) { if (l.getBoundingClientRect().height < max - 0.5) l.style.minHeight = max + "px"; });
        });
    };
    if ("ResizeObserver" in window) {
        var observer = new ResizeObserver(function (entries) { entries.forEach(function (entry) { align(entry.target); }); });
        grids.forEach(function (grid) { observer.observe(grid); });
    } else {
        grids.forEach(align);
    }
})();
