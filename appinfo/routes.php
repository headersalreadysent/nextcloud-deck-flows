<?php

declare(strict_types=1);

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

		['name' => 'rule_api#index', 'url' => '/api/v1/rules', 'verb' => 'GET'],
		['name' => 'rule_api#create', 'url' => '/api/v1/rules', 'verb' => 'POST'],
		['name' => 'rule_api#update', 'url' => '/api/v1/rules/{id}', 'verb' => 'PUT'],
		['name' => 'rule_api#destroy', 'url' => '/api/v1/rules/{id}', 'verb' => 'DELETE'],
		['name' => 'rule_api#runAll', 'url' => '/api/v1/rules/{id}/run-all', 'verb' => 'POST'],
		['name' => 'rule_api#runs', 'url' => '/api/v1/runs', 'verb' => 'GET'],

		['name' => 'lookup_api#boardUsers', 'url' => '/api/v1/boards/{boardId}/users', 'verb' => 'GET'],
		['name' => 'lookup_api#users', 'url' => '/api/v1/users', 'verb' => 'GET'],

		['name' => 'settings_api#index', 'url' => '/api/v1/settings', 'verb' => 'GET'],
		['name' => 'settings_api#update', 'url' => '/api/v1/settings', 'verb' => 'PUT'],
	],
];
