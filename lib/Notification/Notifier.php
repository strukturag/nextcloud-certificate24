<?php

declare(strict_types=1);

/**
 * @copyright Copyright (c) 2022, struktur AG.
 *
 * @author Joachim Bauch <bauch@struktur.de>
 *
 * @license AGPL-3.0
 *
 * This code is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License, version 3,
 * as published by the Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License, version 3,
 * along with this program. If not, see <http://www.gnu.org/licenses/>
 *
 */
namespace OCA\Certificate24\Notification;

use OCA\Certificate24\AppInfo\Application;
use OCA\Certificate24\Requests;
use OCP\HintException;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\RichObjectStrings\Definitions;

class Notifier implements INotifier {
	protected IFactory $lFactory;
	protected IURLGenerator $url;
	protected IUserManager $userManager;
	protected INotificationManager $notificationManager;
	protected Definitions $definitions;
	protected Requests $requests;

	public function __construct(IFactory $lFactory,
		IURLGenerator $url,
		IUserManager $userManager,
		INotificationManager $notificationManager,
		Definitions $definitions,
		Requests $requests) {
		$this->lFactory = $lFactory;
		$this->url = $url;
		$this->userManager = $userManager;
		$this->notificationManager = $notificationManager;
		$this->definitions = $definitions;
		$this->requests = $requests;
	}

	/**
	 * Identifier of the notifier, only use [a-z0-9_]
	 *
	 * @return string
	 * @since 17.0.0
	 */
	public function getID(): string {
		return Application::APP_ID;
	}

	/**
	 * Human readable name describing the notifier
	 *
	 * @return string
	 * @since 17.0.0
	 */
	public function getName(): string {
		return $this->lFactory->get(Application::APP_ID)->t('Certificate24');
	}

	private function rejectPrepare(string $reason): never {
		// Nextcloud 30.0.0 or newer. Referenced by name, as the OCP stubs used
		// for static analysis target an older version without this class.
		$unknownNotificationException = '\OCP\Notification\UnknownNotificationException';
		if (class_exists($unknownNotificationException)) {
			/** @var \Throwable $e */
			$e = new $unknownNotificationException($reason);
			throw $e;
		}

		throw new \InvalidArgumentException($reason);
	}

	/**
	 * @param INotification $notification
	 * @param string $languageCode The code of the language that should be used to prepare the notification
	 * @return INotification
	 * @throws \InvalidArgumentException When the notification was not prepared by a notifier
	 * @since 9.0.0
	 */
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			$this->rejectPrepare('Incorrect app');
		}

		$userId = $notification->getUser();
		$user = $this->userManager->get($userId);
		if (!$user instanceof IUser) {
			throw new AlreadyProcessedException();
		}

		$notification->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg')));

		$l = $this->lFactory->get(Application::APP_ID, $languageCode);
		switch ($notification->getSubject()) {
			case 'share':
				return $this->parseShare($notification, $l);
			case 'sign':
				return $this->parseSign($notification, $l);
			case 'last_signature':
				return $this->parseLastSignature($notification, $l);
		}

		$this->notificationManager->markProcessed($notification);
		$this->rejectPrepare('Unknown subject');
	}

	/**
	 * @throws HintException
	 */
	protected function parseShare(INotification $notification, IL10N $l): INotification {
		$parameters = $notification->getSubjectParameters();
		$request = $this->requests->getRequestById($parameters['request_id']);
		if (!$request) {
			// Request no longer exists.
			throw new AlreadyProcessedException();
		}

		$notification
			->setLink($this->url->linkToRouteAbsolute(Application::APP_ID . '.Page.index') . '#incoming-' . $parameters['request_id']);

		$message = $l->t('{user} requested your signature of "{filename}"');

		$uid = $parameters['sender'];
		$rosParameters = [
			'user' => [
				'type' => 'user',
				'id' => $uid,
				'name' => $this->userManager->getDisplayName($uid) ?? $uid,
			],
			'filename' => [
				'type' => 'highlight',
				'id' => $parameters['filename'],
				'name' => $parameters['filename'],
			],
		];

		$placeholders = $replacements = [];
		foreach ($rosParameters as $placeholder => $parameter) {
			$placeholders[] = '{' . $placeholder . '}';
			if ($parameter['type'] === 'user') {
				$replacements[] = '@' . $parameter['name'];
			} else {
				$replacements[] = $parameter['name'];
			}
		}

		$notification->setParsedSubject(str_replace($placeholders, $replacements, $message));
		$notification->setRichSubject($message, $rosParameters);

		return $notification;
	}

	/**
	 * @throws HintException
	 */
	protected function parseSign(INotification $notification, IL10N $l): INotification {
		$parameters = $notification->getSubjectParameters();
		$notification
			->setLink($this->url->linkToRouteAbsolute(Application::APP_ID . '.Page.index') . '#outgoing-' . $parameters['request_id']);

		$message = $l->t('The file "{filename}" was signed by {user}');

		$request = $parameters['request'];
		$rosParameters = [
			'filename' => [
				'type' => 'highlight',
				'id' => $request['filename'],
				'name' => $request['filename'],
			],
		];
		$recipient = $parameters['recipient'] ?? $request['recipient'];
		$recipient_type = $parameters['recipient_type'] ?? $request['recipient_type'];
		switch ($recipient_type) {
			case 'user':
				$rosParameters['user'] = [
					'type' => 'user',
					'id' => $recipient,
					'name' => $this->userManager->getDisplayName($recipient) ?? $recipient,
				];
				break;
			case 'email':
				$rosParameters['user'] = [
					'type' => 'highlight',
					'id' => $recipient,
					'name' => $recipient,
				];
				break;
		}

		$placeholders = $replacements = [];
		foreach ($rosParameters as $placeholder => $parameter) {
			$placeholders[] = '{' . $placeholder . '}';
			if ($parameter['type'] === 'user') {
				$replacements[] = '@' . $parameter['name'];
			} else {
				$replacements[] = $parameter['name'];
			}
		}

		$notification->setParsedSubject(str_replace($placeholders, $replacements, $message));
		$notification->setRichSubject($message, $rosParameters);

		return $notification;
	}

	/**
	 * @throws HintException
	 */
	protected function parseLastSignature(INotification $notification, IL10N $l): INotification {
		$parameters = $notification->getSubjectParameters();
		$request = $parameters['request'];
		if ($notification->getUser() === $request['user_id']) {
			$url = $this->url->linkToRouteAbsolute(Application::APP_ID . '.Page.index') . '#outgoing-' . $parameters['request_id'];
		} else {
			$url = $this->url->linkToRouteAbsolute(Application::APP_ID . '.Page.index') . '#incoming-' . $parameters['request_id'];
		}
		$notification->setLink($url);

		$message = $l->t('The file "{filename}" was signed by all recipients');

		$rosParameters = [
			'filename' => [
				'type' => 'highlight',
				'id' => $request['filename'],
				'name' => $request['filename'],
			],
		];

		$placeholders = $replacements = [];
		foreach ($rosParameters as $placeholder => $parameter) {
			$placeholders[] = '{' . $placeholder . '}';
			if ($parameter['type'] === 'user') {
				$replacements[] = '@' . $parameter['name'];
			} else {
				$replacements[] = $parameter['name'];
			}
		}

		$notification->setParsedSubject(str_replace($placeholders, $replacements, $message));
		$notification->setRichSubject($message, $rosParameters);

		return $notification;
	}
}
