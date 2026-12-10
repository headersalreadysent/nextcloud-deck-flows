<?php

declare(strict_types=1);

/**
 * Console command registration for occ.
 * Nextcloud's console loader executes this file for every enabled app with
 * $application being the Symfony console application.
 * The same commands are also declared in info.xml; both routes are kept so
 * they work across Nextcloud versions.
 */

use OCA\DeckFlows\Command\DoctorCommand;
use OCA\DeckFlows\Command\RunRuleCommand;
use OCA\DeckFlows\Command\RunTimeRulesCommand;
use OCP\Server;

foreach ([RunRuleCommand::class, RunTimeRulesCommand::class, DoctorCommand::class] as $commandClass) {
	try {
		$application->add(Server::get($commandClass));
	} catch (\Throwable $e) {
		// info.xml registration may have succeeded already; never let a
		// command registration failure break `occ` for the whole instance.
	}
}
