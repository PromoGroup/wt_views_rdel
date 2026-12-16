<?php

namespace Drupal\wt_views_rdel\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RedirectResponse;
/* for get all wids */
	use Drupal\views\Views;
	use Symfony\Component\HttpFoundation\JsonResponse;
	use Symfony\Component\HttpFoundation\Request;
	use Drupal\Component\Utility\Crypt;

class RecordsDeleteBatchController extends ControllerBase {

  /**
   * Starts deletion of watchdog records.
   */
  public function start($token){ $store = \Drupal::service('tempstore.private')->get('wt_views_rdel'); $data = $store->get($token);

		if(empty($data['wids'])){ $this->messenger()->addError('No records found for deletion.');
			return new RedirectResponse(Url::fromRoute('dblog.overview')->toString());
		}

		$store->delete($token);

		/* single delete */ /*$operations = [];
			foreach($data['wids'] as $wid) $operations[] = ['Drupal\wt_views_rdel\Controller\RecordsDeleteBatchController::deleteWid', [$wid],];*/
		/* batch delete */ $total = count($data['wids']);
			$batchSize = $total <= 100 ? 10 : ($total <= 1000 ? 50 : ($total <= 10000 ? 100 : ($total <= 50000 ? 250 : 500)));
			$operations = [];
			foreach(array_chunk($data['wids'], $batchSize) as $wids) {
				$operations[] = [
					'Drupal\\wt_views_rdel\\Controller\\RecordsDeleteBatchController::deleteWids',
					[$wids, $total],
				];
			}

		batch_set([ 'title' => 'Deleting watchdog records', 'operations' => $operations,
			'finished' => 'Drupal\wt_views_rdel\Controller\RecordsDeleteBatchController::finished', 'init_message' => 'Preparing deletion...',
			'progress_message' => 'Deleted @current of @total records.', 'error_message' => 'An error occurred during deletion.',
		]);

		return batch_process($data['destination']);
  }

  /**
   * Deletes one watchdog record.
   */
	/*public static function deleteWid($wid, &$context){
		$deleted = \Drupal::database()->delete('watchdog')->condition('wid', $wid)->execute();
		$context['results']['deleted'] = ($context['results']['deleted'] ?? 0) + $deleted;
	}*/
	/**
	 * Deletes a batch of watchdog records.
	 */
	public static function deleteWids(array $wids, $total, &$context){
		$deleted = \Drupal::database()->delete('watchdog')->condition('wid', $wids, 'IN')->execute();
		$context['results']['deleted'] = ($context['results']['deleted'] ?? 0) + $deleted;
		$context['message'] = 'Deleted ' . $context['results']['deleted'] . ' of ' . $total . ' records.';
	}

  /**
   * Reports deletion results.
   */
  public static function finished($success, $results, $operations){
    if($success){ \Drupal::messenger()->addStatus('Deleted ' . ($results['deleted'] ?? 0) . ' watchdog records.');
    } else { \Drupal::messenger()->addError('Watchdog deletion was not completed.'); }
  }

	/**
	 * Returns all WIDs matching the current View filters.
	 */
	public function getWids(Request $request){ $mins = date('i', REQUEST_TIME);
		$data = json_decode($request->getContent(), TRUE);
		$urlQueries = array_filter($data['exposed_input'], fn($value) => is_array($value) ? array_filter($value) : $value !== '');

		if (empty($data['view_id']) || empty($data['display_id'])) {
			return new JsonResponse(['error' => 'Missing View parameters.'], 400);
		}
		$view = Views::getView($data['view_id']);
		if (!$view || !$view->access($data['display_id'])) { return new JsonResponse(['error' => 'View access denied.'], 403); }
		$referer = $request->headers->get('referer');
		$uriInput = $referer ? Request::create($referer)->query->all() : [];
		$exposedInput = $data['exposed_input'] ?? [];
		$view->setDisplay($data['display_id']);
		$view->initHandlers();
		foreach ($view->filter as $filter){ if (!$filter->isExposed()) { continue; }
		    $identifier = $filter->options['expose']['identifier'];
		    foreach ($exposedInput as $key => $value) {
		        if (preg_match('/^' . preg_quote($identifier, '/') . '\[([^\]]+)\]$/', $key, $matches)) {
		            $exposedInput[$identifier][$matches[1]] = $value;
		            unset($exposedInput[$key]);
		        }
		    }
		    if (empty($filter->options['expose']['multiple'])) { continue; }
		    if (isset($exposedInput[$identifier]) && !is_array($exposedInput[$identifier])) {
		        $exposedInput[$identifier] = [$exposedInput[$identifier]];
		    }
		}
		$view->setExposedInput($exposedInput);
		$view->exposed_data = $exposedInput;

		$view->preExecute(); $view->build();

		$DbSelectData['table'] = reset($view->filter)->table;
		foreach($view->filter as $id => $filter) { if(!$filter->isExposed()){ continue; } $value = $filter->value;
			if (is_array($value)) {
				$value = array_filter($value, fn($item) => $item !== '' && $item !== NULL);
				if (!$value) { continue; }
			} elseif ($value === '' || $value === NULL) { continue; }
			$DbSelectData['fields'][$id] = [ 'table' => $filter->table, 'field' => $filter->realField, 'type' => get_class($filter),
											 'operator' => $filter->operator, 'value' => $value, ];
		}
		/*for db_select*/ $query = \Drupal::database()->select($DbSelectData['table'], 'w');
			$query->fields('w', ['wid']);
			foreach ($DbSelectData['fields'] as $filter) {
				$field = $filter['field']; $operator = $filter['operator']; $value = $filter['value'];
				//if(is_array($value)){ if($operator === 'in' && $value){ $query->condition('w.'.$field, array_values($value), 'IN'); } continue; }
				if (is_array($value)) {
				    if ($filter['type'] === 'Drupal\views\Plugin\views\filter\Date' && !empty($value['value'])) {
				        $date = \DateTime::createFromFormat('!m/d/Y', $value['value']);
				        if($date){ $query->condition('w.' . $field, $date->getTimestamp(), $operator); }
				    } elseif ($operator === 'in' && $value) { $query->condition('w.' . $field, array_values($value), 'IN'); }
				    continue;
				}
				switch ($operator) {
					case 'contains': $query->condition('w.' . $field, '%' . \Drupal::database()->escapeLike($value) . '%', 'LIKE'); break;
					case 'starts': $query->condition('w.' . $field, \Drupal::database()->escapeLike($value) . '%', 'LIKE'); break;
					case 'regular_expression': $query->condition('w.' . $field, $value, 'REGEXP'); break;
					default: $query->condition('w.' . $field, $value, $operator);
				}
			}
		$query->orderBy('wid', 'DESC'); $wids = $query->execute()->fetchCol();
		
		if(false) \Drupal::logger('aTest')->debug("({$mins}) getWids exposed input:" //. "\nurlQueries<pre><code>@urlQueries</code></pre>"
					. "\nexposedInput: @exposedInput"
					//. "\nexposedInput<pre><code>@exposedInput</code></pre>" //. "\nviewFilter<pre><code>@viewFilter</code></pre>"
					. "\nDbSelectData<pre><code>@DbSelectData</code></pre>"//."\nviewFilterS<pre><code>@viewFilterS</code></pre>"
					. "\nSQL: @sql\nArguments: @arguments",
				[ '@exposedInput' => json_encode($exposedInput, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
					'@urlQueries' => print_r($urlQueries,true),
					///*'@exposedInput' => print_r($exposedInput,true),*/ '@viewFilter' => [],// print_r($viewFilter,true),
					//'@viewFilterS' => json_encode(array_keys($viewFilterS)), //
					'@DbSelectData' => print_r($DbSelectData,true), //'@viewFilterS' => print_r($viewFilterS,true),
					'@sql' => (string) $query, '@arguments' => print_r($query->arguments(), TRUE), ]);

		return new JsonResponse([ 'total' => count($wids), 'wids' => $wids, ]);
	}

	/**
	 * Queues selected watchdog records for Batch API deletion.
	 */
	public function queueSelected(Request $request){ $data = json_decode($request->getContent(), TRUE);
		if(empty($data['wids']) || !is_array($data['wids'])){ return new JsonResponse(['error' => 'No records selected.'], 400); }
		
		/*$wids = array_values(array_unique(
			array_filter( array_map('intval', $data['wids']),
				function ($wid){ return $wid > 0; }
		)));*/
		/* validate IDs as int */ $wids = [];
		foreach($data['wids'] as $wid){
			if ( (!is_int($wid) && (!is_string($wid) || !ctype_digit($wid)))
				|| filter_var($wid, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === FALSE
			){ return new JsonResponse(['error' => 'Invalid WID.'], 400); }
			$wids[] = (int) $wid;
		}
		
		$wids = array_values(array_unique($wids));
		if(empty($wids)){ return new JsonResponse(['error' => 'No valid WIDs.'], 400); }

		$destination = $data['destination'] ?? '';
		if(!is_string($destination) || strpos($destination, '/') !== 0 || strpos($destination, '//') === 0){
			$destination = Url::fromRoute('dblog.overview')->toString();
		}
		/* get ajax filters values */ $exposedInput = $data['exposed_input'] ?? [];
			if(is_array($exposedInput) && $exposedInput){ $destinationRequest = Request::create($destination);
				$destinationQuery = $destinationRequest->query->all(); $normalizedInput = [];

				foreach($exposedInput as $key => $value){ //if($key === 'items_per_page'){ continue; }/* Items per page */
					if(preg_match('/^([^\[]+)\[([^\]]+)\]$/', $key, $matches)){
						if(!isset($normalizedInput[$matches[1]]) || !is_array($normalizedInput[$matches[1]])){
							$normalizedInput[$matches[1]] = [];
						}
						$normalizedInput[$matches[1]][$matches[2]] = $value;
					} else { $normalizedInput[$key] = $value; }
				}
				foreach($normalizedInput as $key => $value){ $destinationQuery[$key] = $value; }
				$destinationRequest->query->replace($destinationQuery);
				$queryString = http_build_query($destinationRequest->query->all());
				$destination = $destinationRequest->getPathInfo() . ($queryString ? '?' . $queryString : '');
			}
			/* clear empty vals */ $normalizedInput = array_filter($normalizedInput, function ($value) {
						return is_array($value) ? (bool) array_filter($value, function ($item) {
							return $item !== '' && $item !== NULL;
						}) : $value !== '' && $value !== NULL;
					});
/*\Drupal::logger('aTest')->debug( "queueSelected:\nexposedInput: @input\nnormalizedInput: @normalized\nfinal destination: @destination",
	[ '@input' => print_r($exposedInput, TRUE), '@normalized' => print_r($normalizedInput ?? [], TRUE), '@destination' => $destination, ]
);*/
		$token = Crypt::randomBytesBase64(16);
		\Drupal::service('tempstore.private')->get('wt_views_rdel')->set($token, [ 'wids' => $wids, 'destination' => $destination, ]);

		$batchUrl = Url::fromRoute('wt_views_rdel.batch', [ 'token' => $token, ])->toString();
		return new JsonResponse(['url' => $batchUrl]);
	}

}