console.log('/modules/~wt/wt_views_recode/files/rdelCheckbox.js'); //alert('rdelCheckbox.js');
(function (Drupal){
	let allWids = []; let selectedWids = []; let requestId = 0;

  function getExposedInput(viewId, displayId){
    const formSelector = 'views-exposed-form-' + viewId + '-' + displayId.replace(/_/g, '-');
    const form = document.querySelector(
      'form[data-drupal-selector="' + formSelector + '"], form#' + formSelector
    );

    if(!form){ return {}; }

    const exposedInput = {};

    Array.from(form.elements).forEach(function (element){
      const name = element.name;

      if(!name || /^(form_build_id|form_token|form_id|op|reset)$/.test(name)){ return; }

      if((element.type === 'checkbox' || element.type === 'radio') && !element.checked){ return; }

      if(['submit', 'button', 'reset'].includes(element.type)){ return; }

      const key = name.replace(/\[\]$/, '');
      const values = element.multiple
        ? Array.from(element.selectedOptions).map(function (option){
            return option.value;
          })
        : [element.value];

      values.forEach(function (value){
        if(Object.prototype.hasOwnProperty.call(exposedInput, key)){
          if(!Array.isArray(exposedInput[key])){
            exposedInput[key] = [exposedInput[key]];
          }
          exposedInput[key].push(value);
        }
        else {
          exposedInput[key] = value;
        }
      });
    });

    return exposedInput;
  }

	function updateCheckboxes(){ //console.log('f.updateCheckboxes');
		const pageCheckboxes = document.querySelectorAll('.wt-rdel-row-checkbox'); let selectedOnPage = 0;

		pageCheckboxes.forEach(function (checkbox){
			checkbox.checked = selectedWids.includes(checkbox.value);
			if(checkbox.checked){ selectedOnPage++; }
		});

		const selectAll = document.querySelector('.wt-rdel-select-all');
		if(selectAll){
			selectAll.checked = pageCheckboxes.length > 0 && selectedOnPage === pageCheckboxes.length;
			selectAll.indeterminate = selectedOnPage > 0 && selectedOnPage < pageCheckboxes.length;
		}
		/* pass count to button */ const selectedWidsCount = selectedWids.length;
			const selectedCount = document.querySelector('.wt-rdel-selected-count');
			if(selectedCount){
				selectedCount.textContent = '(' + selectedWidsCount + ')';
				selectedCount.style.display = selectedWidsCount > 0 ? 'inline' : 'none';
			}
		/*selectAll*/ const selectAllButton = document.getElementById('selectAll');
			if(selectAllButton){
				const allFilteredSelected = allWids.length > 0 &&
					selectedWids.length === allWids.length &&
					allWids.every(function (wid){ return selectedWids.includes(wid); });
				selectAllButton.style.display = selectedWidsCount > 0 && !allFilteredSelected ? 'inline' : 'none';
			}
	}

	function loadAllWids(wrapper){ const currentRequest = ++requestId; const viewId = wrapper.dataset.viewId;
		const displayId = wrapper.dataset.displayId; allWids = [];
		return fetch(Drupal.url('admin/reports/dblog/get-wids'), {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({
				view_id: viewId,
				display_id: displayId,
				exposed_input: getExposedInput(viewId, displayId)
			})
		})
			.then(function (response){
				if(!response.ok){ throw new Error('HTTP ' + response.status); }
				return response.json();
			})
			.then(function (result){
				if(currentRequest !== requestId){ return null; }
				allWids = (result.wids || []).map(String);
				/* result data comparison\check */
					const viewTotalRows = document.querySelector('div.view-header')
						?.textContent.trim().match(/Displaying\s+\d+\s*-\s*\d+\s+of\s+(\d+)/)?.[1];
					const widsTotal = result.total;
					const countMismatch = Number(viewTotalRows) !== Number(widsTotal);
					document.querySelector('.wt-rdel-delete-selected').disabled = countMismatch;
					if(countMismatch) alert('Discrepancy in results');
				return true;
			})
			.catch(function (error){
				if(currentRequest === requestId){
					console.error('Failed to load WIDs:', error);
					return false;
				}
				return null;
			});
	}

  Drupal.behaviors.wtViewsRdelCheckbox = {
    attach: function (context){
      const tables = [];

      if(context.matches && context.matches('table.views-table')){
        tables.push(context);
      }

      context.querySelectorAll('table.views-table').forEach(function (table){
        tables.push(table);
      });

      tables.forEach(function (table){
        if(table.dataset.wtRdelCheckbox){
          return;
        }

        const headerRow = table.querySelector('thead tr');

        if(!headerRow){
          return;
        }

        table.querySelectorAll('tbody tr').forEach(function (row){
          const widCell = row.querySelector('.views-field-wid');
          const wid = widCell ? widCell.textContent.trim() : '';

          if(!/^\d+$/.test(wid)){
            return;
          }

          const cell = document.createElement('td');
          cell.className = 'wt-rdel-select-cell';

          const checkbox = document.createElement('input');
          checkbox.type = 'checkbox';
          checkbox.className = 'wt-rdel-row-checkbox';
          checkbox.value = wid;
          checkbox.setAttribute('aria-label', 'Select record ' + wid);

          checkbox.addEventListener('change', function (){ //console.log('change');
            requestId++;
            if(checkbox.checked){ //console.log('if.checked');
              if(!selectedWids.includes(wid)){ selectedWids.push(wid); }
            } else {
              selectedWids = selectedWids.filter(function (selectedWid){
                return selectedWid !== wid;
              });
            }
            updateCheckboxes();
          });

          cell.appendChild(checkbox);
          row.insertBefore(cell, row.firstChild);
        });

        const headerCell = document.createElement('th');
        headerCell.className = 'wt-rdel-select-cell';
        headerCell.scope = 'col';

        const selectAll = document.createElement('input');
        selectAll.type = 'checkbox';
        selectAll.className = 'wt-rdel-select-all';
        selectAll.setAttribute('aria-label', 'Select all records');

		selectAll.addEventListener('change', function (){ requestId++;
			if(!selectAll.checked){ allWids = []; selectedWids = [];
			} else {
				document.querySelectorAll('.wt-rdel-row-checkbox').forEach(function (checkbox){
					if(!selectedWids.includes(checkbox.value)){
						selectedWids.push(checkbox.value);
					}
				});
			}
			updateCheckboxes();
		});

        headerCell.appendChild(selectAll);
        headerRow.insertBefore(headerCell, headerRow.firstChild);

        table.dataset.wtRdelCheckbox = '1';
      });

		const selectAllButtons = [];
		if(context.matches && context.matches('#selectAll')){ selectAllButtons.push(context); }
		context.querySelectorAll('#selectAll').forEach(function (button){ selectAllButtons.push(button); });
		selectAllButtons.forEach(function (button){
			if(button.dataset.wtRdelButton){ return; }
			button.addEventListener('click', function (){ //console.log('selectAllButtons.click');
/*debug ajax filter values */ /*console.clear();
//const exposedInput = wrapper ? getExposedInput(wrapper.dataset.viewId, wrapper.dataset.displayId) : {};
const destination = window.location.pathname + window.location.search;
console.log('Current URL:', window.location.href); //console.log('Exposed input:', exposedInput);
console.log('Batch destination:', destination);
const wrapper2 = button.closest('.wt-rdel-checkbox-wrapper');
console.log('Exposed input:', getExposedInput( wrapper2.dataset.viewId, wrapper2.dataset.displayId ));*/

				const wrapper = button.closest('.wt-rdel-checkbox-wrapper');
				if(!wrapper){ return; }
				button.disabled = true;
				loadAllWids(wrapper).then(function (loaded){
					button.disabled = false;
					if(loaded === null){ return; }
					if(loaded){ selectedWids = allWids.slice(); }
					updateCheckboxes();
				});
			});
			button.dataset.wtRdelButton = '1';
		});

		/* pass selected WIDs to Batch API */ const buttons = [];
		if(context.matches && context.matches('.wt-rdel-delete-selected')){ buttons.push(context); }
		context.querySelectorAll('.wt-rdel-delete-selected').forEach(function (button){ buttons.push(button); });
		buttons.forEach(function (button){
			if(button.dataset.wtRdelButton){ return; }
			/* обработчик Delete selected */
			button.addEventListener('click', function (){
				const selectedWids = window.wtViewsRdelGetSelectedWids(); const wrapper = button.closest('.wt-rdel-checkbox-wrapper');
				if(!selectedWids.length){ return; }
				if(!confirm('Delete ' + selectedWids.length + ' selected records?')){ return; }
				button.disabled = true;
				fetch(Drupal.url('admin/reports/dblog/queue-selected'), {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json'
					},
					body: JSON.stringify({
					    wids: selectedWids,
					    destination: window.location.pathname + window.location.search,
					    exposed_input: wrapper ? getExposedInput(wrapper.dataset.viewId, wrapper.dataset.displayId) : {}
					})
				})
				.then(function (response){
					if(!response.ok){ throw new Error('HTTP ' + response.status); }
					return response.json();
				})
				.then(function (result){
					if(!result.url){ throw new Error('Batch URL not returned.'); }
					window.location.href = result.url;
				})
				.catch(function (error){ console.error('Failed to start deletion:', error); button.disabled = false; });
			});
			button.dataset.wtRdelButton = '1';
		});

    }
  };

  window.wtViewsRdelGetSelectedWids = function (){
    return selectedWids.slice();
  };

})(Drupal);