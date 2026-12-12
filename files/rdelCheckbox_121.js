console.log('/modules/~wt/wt_views_recode/files/rdelCheckbox.js'); //alert('rdelCheckbox.js');
(function (Drupal) {
  Drupal.behaviors.wtViewsRdelCheckbox = {
    attach: function (context) {
      const tables = [];

      if (context.matches && context.matches('table.views-table')){ tables.push(context); }

      context.querySelectorAll('table.views-table').forEach(function (table) { tables.push(table); });

      tables.forEach(function (table) {
        if (table.dataset.wtRdelCheckbox) { return; }

        const headerRow = table.querySelector('thead tr');
        if (!headerRow) { return; }

        const rowCheckboxes = [];

        table.querySelectorAll('tbody tr').forEach(function (row) {
          const widCell = row.querySelector('.views-field-wid');
          const wid = widCell ? widCell.textContent.trim() : '';

          if (!/^\d+$/.test(wid)) { return; }

          const cell = document.createElement('td');
          cell.className = 'wt-rdel-select-cell';

          const checkbox = document.createElement('input');
          checkbox.type = 'checkbox';
          checkbox.className = 'wt-rdel-row-checkbox';
          checkbox.value = wid;
          checkbox.setAttribute('aria-label', 'Select record ' + wid);

          cell.appendChild(checkbox);
          row.insertBefore(cell, row.firstChild);

          rowCheckboxes.push(checkbox);
        });

        const headerCell = document.createElement('th');
        headerCell.className = 'wt-rdel-select-cell';
        headerCell.scope = 'col';

        const selectAll = document.createElement('input');
        selectAll.type = 'checkbox';
        selectAll.className = 'wt-rdel-select-all';
        selectAll.setAttribute('aria-label', 'Select all visible records');

        headerCell.appendChild(selectAll);
        headerRow.insertBefore(headerCell, headerRow.firstChild);

        function updateSelectAll() {
          const checkedCount = rowCheckboxes.filter(function (checkbox) {
            return checkbox.checked;
          }).length;

          selectAll.checked = checkedCount === rowCheckboxes.length;
          selectAll.indeterminate = checkedCount > 0 && checkedCount < rowCheckboxes.length;
        }

        selectAll.addEventListener('change', function () {
          rowCheckboxes.forEach(function (checkbox) {
            checkbox.checked = selectAll.checked;
          });

          updateSelectAll();
        });

        rowCheckboxes.forEach(function (checkbox) {
          checkbox.addEventListener('change', updateSelectAll);
        });

        table.dataset.wtRdelCheckbox = '1';
      });
		
		/* pass all to header Del button */ const buttons = [];
		if (context.matches && context.matches('.wt-rdel-delete-selected')) { buttons.push(context); }
		context.querySelectorAll('.wt-rdel-delete-selected').forEach(function (button) { buttons.push(button); });
		buttons.forEach(function (button) {
			if (button.dataset.wtRdelButton) { return; }
			button.addEventListener('click', function () {
			  const selectedWids = window.wtViewsRdelGetSelectedWids();
			  console.log('Selected WIDs:', selectedWids);
			});
			button.dataset.wtRdelButton = '1';
		});

    }
  };

  window.wtViewsRdelGetSelectedWids = function () {
    return Array.from(
      document.querySelectorAll('.wt-rdel-row-checkbox:checked')
    ).map(function (checkbox) {
      return checkbox.value;
    });
  };

})(Drupal);