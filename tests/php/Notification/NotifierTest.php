<?php

/**
 * @copyright Copyright (c) 2026, struktur AG.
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
namespace OCA\Certificate24\Tests\php\Notification;

use OCA\Certificate24\AppInfo\Application;
use OCA\Certificate24\Notification\Notifier;
use OCA\Certificate24\Requests;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use OCP\RichObjectStrings\Definitions;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;

class NotifierTest extends TestCase {
	/** @var MockObject|IFactory */
	protected $lFactory;
	/** @var MockObject|IURLGenerator */
	protected $url;
	/** @var MockObject|IUserManager */
	protected $userManager;
	/** @var MockObject|INotificationManager */
	protected $notificationManager;
	protected Notifier $notifier;

	public function setUp(): void {
		parent::setUp();

		$this->lFactory = $this->createMock(IFactory::class);
		$this->lFactory
			->method('get')
			->willReturn($this->createMock(IL10N::class));
		$this->url = $this->createMock(IURLGenerator::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->notificationManager = $this->createMock(INotificationManager::class);

		$this->notifier = new Notifier(
			$this->lFactory,
			$this->url,
			$this->userManager,
			$this->notificationManager,
			$this->createMock(Definitions::class),
			$this->createMock(Requests::class),
		);
	}

	/**
	 * Nextcloud 30+ expects an UnknownNotificationException (which extends
	 * \InvalidArgumentException), older versions an \InvalidArgumentException.
	 */
	private function expectRejected(string $message): void {
		$unknownNotificationException = '\OCP\Notification\UnknownNotificationException';
		if (class_exists($unknownNotificationException)) {
			$this->expectException(ltrim($unknownNotificationException, '\\'));
		} else {
			$this->expectException(\InvalidArgumentException::class);
		}
		$this->expectExceptionMessage($message);
	}

	public function testPrepareIncorrectApp(): void {
		/** @var MockObject|INotification $notification */
		$notification = $this->createMock(INotification::class);
		$notification
			->method('getApp')
			->willReturn('other-app');

		$this->userManager
			->expects($this->never())
			->method('get');
		$this->notificationManager
			->expects($this->never())
			->method('markProcessed');

		$this->expectRejected('Incorrect app');
		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareUnknownSubject(): void {
		/** @var MockObject|INotification $notification */
		$notification = $this->createMock(INotification::class);
		$notification
			->method('getApp')
			->willReturn(Application::APP_ID);
		$notification
			->method('getUser')
			->willReturn('user1');
		$notification
			->method('getSubject')
			->willReturn('unknown-subject');

		$this->userManager
			->method('get')
			->with('user1')
			->willReturn($this->createMock(IUser::class));
		$this->notificationManager
			->expects($this->once())
			->method('markProcessed')
			->with($notification);

		$this->expectRejected('Unknown subject');
		$this->notifier->prepare($notification, 'en');
	}
}
