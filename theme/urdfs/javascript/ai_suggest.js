/**
 * Thème URDFS : suggestions personnalisées dans l'assistant IA (étudiant·es).
 * Les données viennent de core_renderer::urdfs_ai_suggestions(). Quand la
 * discussion est vide, des pastilles proposent des questions adaptées ; un clic
 * envoie la question (ou la place dans la zone de saisie si elle est à compléter).
 */
(function() {
    var src = document.getElementById('urdfs-ai-suggest');
    if (!src) {
        return;
    }
    var data;
    try {
        data = JSON.parse(src.textContent);
    } catch (e) {
        return;
    }
    if (!data.items || !data.items.length) {
        return;
    }

    function isEmpty(out) {
        return !out.querySelector('.message');
    }

    function build(out) {
        var box = document.createElement('div');
        box.className = 'urdfs-ai-suggest';
        var h = document.createElement('p');
        h.className = 'urdfs-ai-suggest-title';
        h.textContent = data.title;
        box.appendChild(h);
        data.items.forEach(function(it) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'urdfs-ai-suggest-item';
            var i = document.createElement('i');
            i.className = 'fa-solid fa-' + it.icon;
            i.setAttribute('aria-hidden', 'true');
            var span = document.createElement('span');
            span.textContent = it.label;
            b.appendChild(i);
            b.appendChild(span);
            b.title = it.prompt;
            b.addEventListener('click', function() {
                var root = out.closest('.modal, .block_ai_chat_modal, body');
                var ta = root.querySelector("[data-block_ai_chat-element='inputtextarea']");
                var send = root.querySelector("[data-block_ai_chat-element='submitbutton']");
                if (!ta) {
                    return;
                }
                ta.value = it.prompt;
                ta.dispatchEvent(new Event('input', {bubbles: true}));
                ta.focus();
                if (it.send && send) {
                    box.remove();
                    send.click();
                }
            });
            box.appendChild(b);
        });
        return box;
    }

    function refresh() {
        document.querySelectorAll("[data-block_ai_chat-element='chatoutput']").forEach(function(out) {
            var box = out.querySelector('.urdfs-ai-suggest');
            if (isEmpty(out)) {
                if (!box) {
                    out.appendChild(build(out));
                }
            } else if (box) {
                box.remove();
            }
        });
    }

    new MutationObserver(refresh).observe(document.body, {childList: true, subtree: true});
    refresh();
})();
