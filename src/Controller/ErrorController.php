<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ErrorController as SymfonyErrorController;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Throwable;
use Twig\Error\Error as TwigError;

/**
 * Error responses for JSON APIs, web apps and hybrids of both.
 *
 * The app.error_format parameter picks the format: json, html or auto.
 *
 * JSON: {"errors":true, "msg":"...", "code":400|404|500...}
 *   - HTTP exceptions keep their status code
 *   - system errors are 500: PDO, PHP, Twig and mailer errors, or an exception caused by one
 *   - other exceptions use their own code if it's a known HTTP error status, else 400
 *
 * HTML: Symfony's debug page when debug is on, else templates/error/exception.html.twig.
 *   - HTTP exceptions keep their status code, everything else is 500
 *
 * System error messages are masked outside dev in both formats.
 */
class ErrorController extends AbstractController
{
	/**
	 * @param string[] $jsonPaths path prefixes that always get JSON in auto mode
	 */
	public function __construct(
		#[Autowire(service: 'error_controller')]
		private readonly SymfonyErrorController $symfonyErrors,
		#[Autowire(param: 'app.error_format')]
		private readonly string $format,
		#[Autowire(param: 'app.error_json_paths')]
		private readonly array $jsonPaths,
		#[Autowire(param: 'kernel.environment')]
		private readonly string $environment,
		#[Autowire(param: 'kernel.debug')]
		private readonly bool $debug,
	)
	{
		if (!in_array($format, ['auto', 'json', 'html'], true))
		{
			throw new \InvalidArgumentException("app.error_format must be auto, json or html, not \"$format\".");
		}
	}

	/**
	 * @param bool $showException false when previewing the page at /_error/{code}
	 */
	public function show(Throwable $exception, Request $request, bool $showException = true): Response
	{
		if ($this->wantsJson($request))
		{
			return $this->jsonError($exception);
		}
		if ($this->debug && $showException)
		{
			return ($this->symfonyErrors)($exception);
		}
		return $this->pageError($exception, $request);
	}

	private function wantsJson(Request $request): bool
	{
		if ($this->format !== 'auto')
		{
			return $this->format === 'json';
		}
		$path = $request->getPathInfo();
		foreach ($this->jsonPaths as $prefix)
		{
			$prefix = rtrim($prefix, '/');
			if ($path === $prefix || str_starts_with($path, $prefix . '/'))
			{
				return true;
			}
		}
		// The route's _format, else the Accept header
		return $request->getPreferredFormat() === 'json';
	}

	private function jsonError(Throwable $exception): JsonResponse
	{
		if ($exception instanceof HttpExceptionInterface)
		{
			$code = $exception->getStatusCode();
		}
		elseif ($this->isSystemError($exception))
		{
			$code = 500;
		}
		else
		{
			$raw_code = $exception->getCode();
			$code = is_int($raw_code) && $raw_code >= 400 && isset(Response::$statusTexts[$raw_code]) ? $raw_code : 400;
		}

		$response = new JsonResponse(null, $code, $this->httpHeaders($exception));
		// Driver messages aren't always valid UTF-8
		$response->setEncodingOptions($response->getEncodingOptions() | JSON_INVALID_UTF8_SUBSTITUTE);
		return $response->setData([
			'errors' => true,
			'msg' => $this->safeMessage($exception),
			'code' => $code,
		]);
	}

	private function pageError(Throwable $exception, Request $request): Response
	{
		$status_code = $exception instanceof HttpExceptionInterface
			? $exception->getStatusCode()
			: Response::HTTP_INTERNAL_SERVER_ERROR;

		return $this->render('error/exception.html.twig', [
			'exception_message' => $this->safeMessage($exception),
			'referer' => $request->headers->get('referer') ?: 'none',
			'webmaster_email' => $this->getParameter('app.email_webmaster'),
			'show_details' => $this->environment !== 'prod',
			'status_code' => $status_code,
			'status_text' => Response::$statusTexts[$status_code] ?? null,
		], new Response('', $status_code, ['Content-Type' => 'text/html; charset=UTF-8'] + $this->httpHeaders($exception)));
	}

	/**
	 * HTTP exceptions are deliberate, so their status and message stand whatever caused them.
	 */
	private function isSystemError(Throwable $exception): bool
	{
		if ($exception instanceof HttpExceptionInterface)
		{
			return false;
		}
		for ($e = $exception; $e !== null; $e = $e->getPrevious())
		{
			if ($e instanceof \PDOException || $e instanceof \Error || $e instanceof \ErrorException
				|| $e instanceof TwigError || $e instanceof MailerException)
			{
				return true;
			}
		}
		return false;
	}

	/**
	 * Hides system error details outside dev. Symfony already logs the original.
	 */
	private function safeMessage(Throwable $exception): string
	{
		return $this->isSystemError($exception) && $this->environment !== 'dev'
			? 'Internal Server Error'
			: $exception->getMessage();
	}

	/**
	 * Headers such as Allow (405) and Retry-After (429).
	 */
	private function httpHeaders(Throwable $exception): array
	{
		return $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
	}
}
