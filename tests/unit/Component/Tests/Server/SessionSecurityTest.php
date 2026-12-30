<?php

declare(strict_types=1);

namespace Imi\Test\Component\Tests\Server;

use Imi\RequestContext;
use Imi\Server\Session\Handler\Base;
use Imi\Server\Session\Handler\File;
use Imi\Server\Session\SessionManager;
use Imi\Test\BaseTest;

/**
 * @testdox Session id path traversal
 */
class SessionSecurityTest extends BaseTest
{
    public function testValidSessionId(): void
    {
        $this->assertTrue(SessionManager::isValidSessionId('0123456789abcdef0123456789abcdef'));
        $this->assertFalse(SessionManager::isValidSessionId(null));
        $this->assertFalse(SessionManager::isValidSessionId(''));
        $this->assertFalse(SessionManager::isValidSessionId('0123456789ABCDEF0123456789ABCDEF'));
        $this->assertFalse(SessionManager::isValidSessionId('0123456789abcdef0123456789abcde'));
        $this->assertFalse(SessionManager::isValidSessionId('0123456789abcdef0123456789abcdef0'));
        $this->assertFalse(SessionManager::isValidSessionId('0123456789abcdef0123456789abcdeg'));
        $this->assertFalse(SessionManager::isValidSessionId('../../x'));
        $this->assertFalse(SessionManager::isValidSessionId('../../../../tmp/planted'));
        $this->assertFalse(SessionManager::isValidSessionId('../../../other-app/.runtime/.session/0123456789abcdef0123456789abcdef'));
        $this->assertFalse(SessionManager::isValidSessionId('..\\..\\x'));
    }

    public function testStartTreatsInvalidSessionIdAsNew(): void
    {
        $handler = new class() extends Base {
            public array $readIds = [];

            public function __init(): void
            {
            }

            public function createSessionId(): string
            {
                return 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
            }

            public function read(string $sessionId): string
            {
                $this->readIds[] = $sessionId;

                return '';
            }

            public function write(string $sessionId, string $sessionData, int $maxLifeTime): void
            {
            }

            public function destroy(string $sessionId): void
            {
            }

            public function gc(int $maxLifeTime): void
            {
            }
        };
        $server = new class($handler) {
            private object $handler;

            public function __construct(object $handler)
            {
                $this->handler = $handler;
            }

            public function getBean(string $name, string ...$params): object
            {
                return $this->handler;
            }
        };
        $oldServer = RequestContext::get('server');
        RequestContext::set('server', $server);
        try
        {
            $manager = new SessionManager();
            $manager->start('../../../../tmp/planted');
            $this->assertTrue($manager->isNewSession());
            $this->assertSame('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $manager->getId());
            $this->assertSame([], $handler->readIds);

            $validManager = new SessionManager();
            $validManager->start('0123456789abcdef0123456789abcdef');
            $this->assertFalse($validManager->isNewSession());
            $this->assertSame('0123456789abcdef0123456789abcdef', $validManager->getId());
            $this->assertSame(['0123456789abcdef0123456789abcdef'], $handler->readIds);
        }
        finally
        {
            RequestContext::set('server', $oldServer);
        }
    }

    public function testFileHandlerStaysInsideSavePath(): void
    {
        $handler = new class() extends File {
            public function __construct()
            {
                $this->savePath = 'session-test';
            }
        };
        $ds = \DIRECTORY_SEPARATOR;
        $this->assertSame('session-test' . $ds . '0123456789abcdef0123456789abcdef.session', $handler->getFileName('0123456789abcdef0123456789abcdef'));
        $this->assertSame('session-test' . $ds . 'planted.session', $handler->getFileName('../../../../tmp/planted'));
        $this->assertSame('session-test' . $ds . 'keep.session', $handler->getFileName('../../../other-app/.runtime/.session/keep'));
    }

    public function testTraversalSessionIdCannotTouchOutsideFile(): void
    {
        $base = sys_get_temp_dir() . '/imi-session-security-' . bin2hex(random_bytes(4));
        $savePath = $base . '/sessions';
        mkdir($savePath, 0777, true);
        $target = $base . '/planted.session';
        $original = 'a:1:{s:4:"user";s:5:"admin";}';
        file_put_contents($target, $original);
        $handler = new class($savePath) extends File {
            public function __construct(string $savePath)
            {
                $this->savePath = $savePath;
            }

            public function __init(): void
            {
            }
        };
        try
        {
            $handler->write('../planted', 'a:1:{s:4:"user";s:7:"mallory";}', 3600);
            $this->assertSame($original, file_get_contents($target));
            $handler->destroy('../planted');
            $this->assertFileExists($target);
        }
        finally
        {
            @unlink($savePath . '/planted.session');
            @unlink($target);
            @rmdir($savePath);
            @rmdir($base);
        }
    }

    public function testCreateSessionIdIsUnpredictable(): void
    {
        $handler = new class() extends Base {
            public function __init(): void
            {
            }

            public function read(string $sessionId): string
            {
                return '';
            }

            public function write(string $sessionId, string $sessionData, int $maxLifeTime): void
            {
            }

            public function destroy(string $sessionId): void
            {
            }

            public function gc(int $maxLifeTime): void
            {
            }
        };
        $ids = [];
        for ($i = 0; $i < 100; ++$i)
        {
            $id = $handler->createSessionId();
            $this->assertTrue(SessionManager::isValidSessionId($id));
            $ids[$id] = true;
        }
        $this->assertCount(100, $ids);
    }
}
