<?php

declare(strict_types=1);

use PSN100\Application;
use PSN100\ApplicationContainer;
use PSN100\Database;
use PSN100\GameRepository;
use PSN100\HttpRequest;
use PSN100\PaginationRenderer;
use PSN100\PlayerRepository;
use PSN100\Router;
use PSN100\RouteResultResponder;
use PSN100\TemplateRenderer;
use PSN100\TrophyRepository;

require_once __DIR__ . '/TestCase.php';

final class ApplicationContainerTestDatabase extends Database
{
    public function __construct()
    {
        // Intentionally bypass the parent constructor to avoid opening a real
        // database connection during tests.
    }
}

final class ApplicationContainerTest extends TestCase
{
    private ApplicationContainerTestDatabase $database;

    private PaginationRenderer $paginationRenderer;

    private ApplicationContainer $container;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $originalServer = null;

    protected function setUp(): void
    {
        $this->originalServer = isset($_SERVER) ? $_SERVER : null;

        $this->database = new ApplicationContainerTestDatabase();
        $this->paginationRenderer = new PaginationRenderer();

        $this->container = new ApplicationContainer(
            $this->database,
            $this->paginationRenderer
        );
    }

    protected function tearDown(): void
    {
        if ($this->originalServer === null) {
            unset($_SERVER);
        } else {
            $_SERVER = $this->originalServer;
        }
    }

    public function testGettersReturnInjectedDependencies(): void
    {
        $this->assertSame($this->database, $this->container->getDatabase());
        $this->assertSame($this->paginationRenderer, $this->container->getPaginationRenderer());
    }

    public function testRepositoryAccessReturnsMemoizedInstances(): void
    {
        $gameRepository = $this->container->getGameRepository();
        $trophyRepository = $this->container->getTrophyRepository();
        $playerRepository = $this->container->getPlayerRepository();

        $this->assertSame($gameRepository, $this->container->getGameRepository());
        $this->assertSame($trophyRepository, $this->container->getTrophyRepository());
        $this->assertSame($playerRepository, $this->container->getPlayerRepository());

        $this->assertRepositoryUsesDatabase(GameRepository::class, $gameRepository);
        $this->assertRepositoryUsesDatabase(TrophyRepository::class, $trophyRepository);
        $this->assertRepositoryUsesDatabase(PlayerRepository::class, $playerRepository);
    }

    public function testGetRouterReturnsSameInstanceWithTheRepositories(): void
    {
        $router = $this->container->getRouter();

        $this->assertSame($router, $this->container->getRouter());

        $repositories = [
            'gameRepository' => $this->container->getGameRepository(),
            'trophyRepository' => $this->container->getTrophyRepository(),
            'playerRepository' => $this->container->getPlayerRepository(),
        ];
        foreach ($repositories as $property => $repository) {
            $this->assertSame($repository, new ReflectionProperty(Router::class, $property)->getValue($router));
        }
    }

    public function testGetTemplateRendererReturnsMemoizedInstanceWithDependencies(): void
    {
        $templateRenderer = $this->container->getTemplateRenderer();

        $this->assertSame($templateRenderer, $this->container->getTemplateRenderer());

        $databaseProperty = new ReflectionProperty(TemplateRenderer::class, 'database');
        $this->assertSame($this->database, $databaseProperty->getValue($templateRenderer));

        $paginationRendererProperty = new ReflectionProperty(TemplateRenderer::class, 'paginationRenderer');
        $this->assertSame($this->paginationRenderer, $paginationRendererProperty->getValue($templateRenderer));
    }

    public function testCreateApplicationSharesRouterTemplateRendererAndRequest(): void
    {
        $request = new HttpRequest(['REQUEST_URI' => '/application-test']);

        $application = $this->container->createApplication($request);

        $this->assertTrue($application instanceof Application);

        $routerProperty = new ReflectionProperty(Application::class, 'router');
        $this->assertSame($this->container->getRouter(), $routerProperty->getValue($application));

        $requestProperty = new ReflectionProperty(Application::class, 'request');
        $this->assertSame($request, $requestProperty->getValue($application));

        $responderProperty = new ReflectionProperty(Application::class, 'routeResultResponder');
        $routeResultResponder = $responderProperty->getValue($application);

        $this->assertTrue($routeResultResponder instanceof RouteResultResponder);

        $templateRendererProperty = new ReflectionProperty(RouteResultResponder::class, 'templateRenderer');
        $this->assertSame($this->container->getTemplateRenderer(), $templateRendererProperty->getValue($routeResultResponder));
    }

    public function testCreateRequestFromGlobalsUsesServerSuperglobal(): void
    {
        $_SERVER = [
            'SCRIPT_URL' => '  /from-script  ',
            'REQUEST_URI' => '/from-request',
        ];

        $request = $this->container->createRequestFromGlobals();

        $this->assertTrue($request instanceof HttpRequest);
        $this->assertSame('/from-script', $request->getResolvedUri());
    }

    /**
     * @template T of object
     * @param class-string<T> $expectedClass
     * @param T $repository
     */
    private function assertRepositoryUsesDatabase(string $expectedClass, object $repository): void
    {
        $this->assertTrue($repository instanceof $expectedClass);

        $databaseProperty = new ReflectionProperty($expectedClass, 'database');

        $this->assertSame($this->database, $databaseProperty->getValue($repository));
    }
}
