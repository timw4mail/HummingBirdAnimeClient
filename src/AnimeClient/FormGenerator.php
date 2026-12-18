<?php declare(strict_types=1);
/**
 * Hummingbird Anime List Client
 *
 * An API client for Kitsu to manage anime and manga watch lists
 *
 * PHP version 8.4
 *
 * @copyright   2015 - 2026  Timothy J. Warren <tim@timshome.page>
 * @license     http://www.opensource.org/licenses/mit-license.html  MIT License
 * @version     6
 * @link        https://git.timshomepage.net/timw4mail/HummingBirdAnimeClient
 */

namespace Aviat\AnimeClient;

use Aura\Html\Helper\Input;
use Aura\Html\HelperLocator;
use Stringable;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Di\Exception\ContainerException;
use Aviat\Ion\Di\Exception\NotFoundException;

/**
 * Helper object to manage form generation, especially for config editing
 */
final class FormGenerator
{
	/**
	 * Html generation helper
	 */
	private HelperLocator $helper;

	/**
	 * FormGenerator constructor.
	 *
	 * @throws ContainerException
	 * @throws NotFoundException
	 */
	private function __construct(ContainerInterface $container)
	{
		$this->helper = $container->get('html-helper');
	}

	/**
	 * Create a new FormGenerator
	 */
	public static function new(ContainerInterface $container): self
	{
		return new self($container);
	}

	/**
	 * Generate the html structure of the form
	 * @param array<string, mixed> $form
	 */
	public function generate(string $name, array $form): string
	{
		$type = $form['type'];
		$display = $form['display'] ?? true;
		$value = $form['value'] ?? $form['default'] ?? '';

		if ($display === false)
		{
			return $this->renderInput([
				'type' => 'hidden',
				'name' => $name,
				'value' => $value,
			]);
		}

		$params = [
			'name' => $name,
			'value' => $value,
			'attribs' => [
				'id' => $name,
			],
		];

		switch ($type)
		{
			case 'boolean':
				$params['type'] = 'radio';
				$params['options'] = [
					'1' => 'Yes',
					'0' => 'No',
				];
				$params['strict'] = true;
				unset($params['attribs']['id']);
				break;

			case 'string':
				$params['type'] = 'text';
				break;

			case 'number':
				$params['type'] = 'number';
				$params['attribs']['min'] = '1';
				break;

			case 'list':
				$params['type'] = 'textarea';
				$params['attribs']['rows'] = '5';
				if (is_array($value))
				{
					$params['value'] = implode("\n", array_map(strval(...), $value));
				}
				break;

			case 'select':
				$params['type'] = 'select';
				$params['options'] = array_flip($form['options']);
				break;

			default:
				break;
		}

		foreach (['readonly', 'disabled'] as $key)
		{
			if (! (array_key_exists($key, $form) && $form[$key] !== false))
			{
				continue;
			}

			$params['attribs'][$key] = $form[$key];
		}

		return $this->renderInput($params);
	}

	/**
	 * Render an input element using the Aura.Html input helper
	 *
	 * @param array<string, mixed> $spec
	 */
	private function renderInput(array $spec): string
	{
		/** @var Input $input */
		$input = $this->helper->get('input');
		$result = $input($spec);

		return (is_string($result) || $result instanceof Stringable) ? (string) $result : '';
	}
}
