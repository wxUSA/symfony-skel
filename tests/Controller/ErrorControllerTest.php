<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\ErrorController;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportException;
use Throwable;
use Twig\Error\RuntimeError;

class ErrorControllerTest extends KernelTestCase
{
	private function show(
		Throwable $exception,
		string $path = '/api/x',
		string $format = 'auto',
		string $environment = 'prod',
		bool $debug = false,
		string $accept = 'text/html',
		bool $show_exception = true,
	): Response
	{
		$container = self::getContainer();
		$controller = new ErrorController($container->get('error_controller'), $format, ['/api'], $environment, $debug);
		$controller->setContainer($container->get(ErrorController::class)->setContainer($container));
		$request = Request::create($path, server: ['HTTP_ACCEPT' => $accept]);
		return $controller->show($exception, $request, $show_exception);
	}

	public static function jsonCases(): iterable
	{
		yield 'HTTP exception' => [new NotFoundHttpException('No station'), 404, 'No station'];
		yield 'no code' => [new \RuntimeException('Bad input'), 400, 'Bad input'];
		yield 'HTTP code' => [new \RuntimeException('Conflict', 409), 409, 'Conflict'];
		yield 'success code' => [new \RuntimeException('Odd', 200), 400, 'Odd'];
		yield 'unknown status code' => [new \RuntimeException('Odd', 535), 400, 'Odd'];
		yield 'HTTP exception caused by PDO' => [new NotFoundHttpException('No station', new \PDOException('SELECT secret')), 404, 'No station'];
		yield 'wrapped PDO error' => [new \RuntimeException('SELECT secret', 0, new \PDOException('SELECT secret')), 500, 'Internal Server Error'];
		yield 'Twig error' => [new RuntimeError('SELECT secret'), 500, 'Internal Server Error'];
		yield 'mailer error' => [new TransportException('smtp user', 535), 500, 'Internal Server Error'];
		yield 'PHP warning' => [new \ErrorException('Undefined key'), 500, 'Internal Server Error'];
		yield 'PDO error' => [new \PDOException('SELECT secret'), 500, 'Internal Server Error'];
		yield 'engine error' => [new \TypeError('foo() on null'), 500, 'Internal Server Error'];
	}

	#[DataProvider('jsonCases')]
	public function testJsonCodesAndMasking(Throwable $exception, int $code, string $msg): void
	{
		$response = $this->show($exception);
		$this->assertSame($code, $response->getStatusCode());
		$this->assertSame(['errors' => true, 'msg' => $msg, 'code' => $code], json_decode($response->getContent(), true));
	}

	public function testDevShowsSystemErrors(): void
	{
		$response = $this->show(new \PDOException("bad byte \xff"), environment: 'dev', debug: true);
		$this->assertStringStartsWith('bad byte', json_decode($response->getContent(), true)['msg']);
	}

	public function testHttpHeadersAreKept(): void
	{
		$exception = new MethodNotAllowedHttpException(['GET', 'HEAD']);
		$this->assertSame('GET, HEAD', $this->show($exception)->headers->get('Allow'));
		$this->assertSame('GET, HEAD', $this->show($exception, '/page')->headers->get('Allow'));
	}

	public static function formatCases(): iterable
	{
		yield 'auto, API path' => ['auto', '/api/x', 'text/html', true];
		yield 'auto, API root' => ['auto', '/api', 'text/html', true];
		yield 'auto, similar path' => ['auto', '/apiary', 'text/html', false];
		yield 'auto, page' => ['auto', '/page', 'text/html,*/*;q=0.8', false];
		yield 'auto, page asking for JSON' => ['auto', '/page', 'application/json', true];
		yield 'json' => ['json', '/page', 'text/html', true];
		yield 'html' => ['html', '/api/x', 'application/json', false];
	}

	#[DataProvider('formatCases')]
	public function testFormat(string $format, string $path, string $accept, bool $is_json): void
	{
		$response = $this->show(new NotFoundHttpException('Nope'), $path, $format, accept: $accept);
		$this->assertSame(404, $response->getStatusCode());
		$this->assertSame($is_json, json_validate($response->getContent()));
	}

	public function testPageHidesDetailsInProd(): void
	{
		$response = $this->show(new \RuntimeException('secret path'), '/page');
		$this->assertSame(500, $response->getStatusCode());
		$this->assertStringStartsWith('text/html', $response->headers->get('Content-Type'));
		$this->assertStringContainsString('An Error Occurred', $response->getContent());
		$this->assertStringNotContainsString('secret path', $response->getContent());
	}

	public function testDebugPageAndPreview(): void
	{
		$exception = new NotFoundHttpException('Nope');
		$debug = $this->show($exception, '/page', environment: 'dev', debug: true);
		$preview = $this->show($exception, '/page', environment: 'dev', debug: true, show_exception: false);
		$this->assertStringNotContainsString('Need help?', $debug->getContent());
		$this->assertStringContainsString('Need help?', $preview->getContent());
	}

	public function testKernelUsesTheController(): void
	{
		$response = self::bootKernel()->handle(Request::create('/api/missing'));
		$this->assertSame(404, $response->getStatusCode());
		$this->assertSame(404, json_decode($response->getContent(), true)['code']);
	}
}
