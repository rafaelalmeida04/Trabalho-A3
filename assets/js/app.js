// Minos · interações do front-end
(function () {
  'use strict';

  // Menu lateral no celular
  var btn = document.getElementById('menuBtn');
  var sidebar = document.getElementById('sidebar');
  var backdrop = document.getElementById('backdrop');
  function toggle(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('open', open);
    if (backdrop) backdrop.classList.toggle('show', open);
  }
  if (btn) btn.addEventListener('click', function () { toggle(!sidebar.classList.contains('open')); });
  if (backdrop) backdrop.addEventListener('click', function () { toggle(false); });

  // Confirmação de ações destrutivas: <form data-confirm="...">
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  // Alertas somem sozinhos
  document.querySelectorAll('.alert-success').forEach(function (a) {
    setTimeout(function () { a.classList.add('fade'); }, 4000);
  });

  // Formulário de empréstimo: mostra disponibilidade do material escolhido
  var sel = document.getElementById('material_id');
  var info = document.getElementById('dispInfo');
  var qtd = document.getElementById('quantidade');
  function atualizaDisp() {
    if (!sel || !info) return;
    var opt = sel.options[sel.selectedIndex];
    var disp = opt ? opt.getAttribute('data-disp') : null;
    if (disp === null) { info.textContent = ''; return; }
    info.textContent = disp + ' unidade(s) disponível(is)';
    info.className = 'hint ' + (parseInt(disp, 10) > 0 ? 'ok' : 'danger');
    if (qtd) qtd.max = Math.max(1, parseInt(disp, 10));
  }
  if (sel) { sel.addEventListener('change', atualizaDisp); atualizaDisp(); }

  // Filtro instantâneo de tabelas: <input data-filter="#tabela">
  document.querySelectorAll('input[data-filter]').forEach(function (inp) {
    var tbl = document.querySelector(inp.getAttribute('data-filter'));
    if (!tbl) return;
    inp.addEventListener('input', function () {
      var t = inp.value.toLowerCase();
      tbl.querySelectorAll('tbody tr').forEach(function (tr) {
        tr.style.display = tr.textContent.toLowerCase().indexOf(t) >= 0 ? '' : 'none';
      });
    });
  });
})();
