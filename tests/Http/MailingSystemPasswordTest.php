<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace BackOfficeDefaultTwigBundle\Tests\Http;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * Configuration > Mailing system, the SMTP password: written from the page, never read
 * back into it.
 */
final class MailingSystemPasswordTest extends WebIntegrationTestCase
{
    private const URL = '/admin/configuration/mailingSystem';
    private const PASSWORD = 'smtp-password-of-the-shop';
    // Any of them set makes the page read-only (ConfigQuery::isSmtpInEnv()); .env sets MAILER_DSN.
    private const SMTP_ENV = ['SMTP_ENABLED', 'SMTP_HOST', 'MAILER_DSN'];

    /** @var array<string, mixed> */
    private array $smtpEnv = [];

    private ?AdminSessionInjector $injector = null;

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        foreach (self::SMTP_ENV as $name) {
            if (\array_key_exists($name, $_ENV)) {
                $this->smtpEnv[$name] = $_ENV[$name];
                unset($_ENV[$name]);
            }
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $this->factory = new FixtureFactory($this->getPropelConnection());
    }

    protected function tearDown(): void
    {
        $this->injector?->clear();
        ConfigQuery::resetCache();

        foreach ($this->smtpEnv as $name => $value) {
            $_ENV[$name] = $value;
        }
        $this->smtpEnv = [];

        parent::tearDown();
    }

    public function testThePageNeverCarriesTheStoredPassword(): void
    {
        $this->injector?->setAdmin($this->factory->admin());
        $this->client->request('GET', self::URL);
        $this->givenAStoredPassword();

        $page = $this->client->request('GET', self::URL);

        self::assertStringNotContainsString(self::PASSWORD, (string) $this->client->getResponse()->getContent());
        self::assertSame('', $this->passwordField($page)->attr('value') ?? '');
        self::assertNotSame('', $this->passwordField($page)->attr('placeholder') ?? '');
    }

    public function testAPasswordLeftEmptyKeepsTheStoredOne(): void
    {
        $this->injector?->setAdmin($this->factory->admin());
        $this->client->request('GET', self::URL);
        $this->givenAStoredPassword();

        $form = $this->client->request('GET', self::URL)->filter('form[data-testid="mailing-system-form"]')->form([
            'thelia_mailing_system_modification[host]' => 'smtp.example.com',
        ]);
        $this->client->submit($form);

        ConfigQuery::resetCache();
        self::assertSame('smtp.example.com', ConfigQuery::getSmtpHost());
        self::assertSame(self::PASSWORD, ConfigQuery::getSmtpPassword());
    }

    public function testAPasswordTypedReplacesTheStoredOne(): void
    {
        $this->injector?->setAdmin($this->factory->admin());
        $this->client->request('GET', self::URL);
        $this->givenAStoredPassword();

        $form = $this->client->request('GET', self::URL)->filter('form[data-testid="mailing-system-form"]')->form([
            'thelia_mailing_system_modification[password]' => 'a-new-password',
        ]);
        $this->client->submit($form);

        ConfigQuery::resetCache();
        self::assertSame('a-new-password', ConfigQuery::getSmtpPassword());
    }

    private function passwordField(Crawler $page): Crawler
    {
        $field = $page->filter('input[name="thelia_mailing_system_modification[password]"]');
        self::assertCount(1, $field);
        self::assertNull($field->attr('disabled'), 'The page is read-only: SMTP is configured in the environment.');

        return $field;
    }

    /**
     * Written after the first request: a config write before it loses the session.
     */
    private function givenAStoredPassword(): void
    {
        ConfigQuery::setSmtpPassword(self::PASSWORD);
        ConfigQuery::resetCache();
    }
}
