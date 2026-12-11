<?php

namespace AltDesign\AltRedirect\Models;

use AltDesign\AltRedirect\Events\RedirectCreated;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Statamic\Facades\User;

class Redirect extends Model
{
	 public static array $oldUris = [];

	protected $fillable = [
		'from_md5',
		'from',
		'to',
		'redirect_type',
		'sites',
		'is_regex',
	];

	protected $casts = [
		'sites' => 'array',
		'is_regex' => 'bool',
	];

	protected static function booted(): void
	{
		self::creating(static function (Redirect $redirect): void {
			$redirect->created_by ??= self::currentUserId();
		});

		self::created(static function (Redirect $redirect): void {
			RedirectCreated::dispatch($redirect);
		});
	}

	public static function make(
		string $from,
		string $to,
		string $redirectType,
		array|Collection $sites,
		?bool $isRegex = false,
	): Redirect {
		$from = ltrim($from, '/');

		$redirect = new Redirect();
		$redirect->fill([
			'from_md5' => md5($from),
			'is_regex' => $isRegex,
			'from' => $from,
			'to' => ltrim($to, '/'),
			'redirect_type' => $redirectType,
			'sites' => $sites,
		]);

		return $redirect;
	}

	public static function currentUserId(): ?string
	{
		return User::current()?->id();
	}

	public static function getByFromMd5(string $from): ?Redirect
	{
		return Redirect::query()->where('from_md5', $from)->first();
	}

	public static function getRegexRedirect(string $from): ?Redirect
	{
		return Redirect::query()
			->whereRaw('? ~ "from"', [$from])
			->where('is_regex', true)
			->first();
	}

	public function validateRedirect(): ?array
	{
		if ($this->to === $this->from) {
			return [
				'message' => "'To' and 'From' addresses cannot be identical",
				'errors' => [
					'from' => ['This field must be unique.'],
					'to' => ['This field must be unique.'],
				],
			];
		}

		if ($this->is_regex && $redirect = Redirect::getOverlapRegexRedirects($this->from)) {
			return [
				'message' => "Regex overlap with existing redirect: $redirect->from",
				'errors' => [
					'is_regex' => ["Regex overlap with existing redirect: $redirect->from"],
				],
			];
		}

		if (Redirect::query()->where('from', $this->to)->where('to', $this->from)->exists()) {
			return [
				'message' => "Existing redirect with opposite from and to exist creating a loop",
				'errors' => [
					'from' => ["Existing redirect with opposite from and to exist creating a loop"],
					'to' => ["Existing redirect with opposite from and to exist creating a loop"],
				],
			];
		}

		try {
			$maxDepth = config('alt_redirect.redirect_chain_max_length', 100);
			$this->getRecursiveRedirect($this, $maxDepth);
		} catch (Exception $e) {
			return [
				'message' => "Loop detected",
				'errors' => [
					'from' => ["Loop detected"],
					'to' => ["Loop detected"],
				],
			];
		}

		return null;
	}

	private function getOverlapRegexRedirects(string $from): ?Redirect
	{
		if ($overlap = self::getRegexRedirect($from)) {
			return $overlap;
		}

		return Redirect::query()
			->whereRaw('"from" ~ ?', [$from])
			->where('is_regex', true)
			->first();
	}

	// Retrieve the final URL of a redirect chain, or just the single redirect if no chain exists.
	public static function getRecursiveRedirect(Redirect $redirect, int $maxDepth = 100, &$visited = [], int $depth = 0): Redirect
	{
		$fromMd5 = md5($redirect->from);

		if (in_array($fromMd5, $visited) || $depth === $maxDepth) {
			abort(500, "Redirect loop detected");
		}

		$visited[] = $fromMd5;

		// Check if any direct redirects
		if ($nextRedirect = self::getByFromMd5(md5($redirect->to))) {
			$depth += 1;
			return self::getRecursiveRedirect($nextRedirect, $maxDepth, $visited, $depth);
		}

		// Check if any regex redirects
		if ($nextRedirect = self::getRegexRedirect($redirect->to)) {
			$redirectTo = preg_replace('#' . $nextRedirect->from . '#', $nextRedirect->to, $redirect->to);

			// check if the regex redirect, redirects back to from
			if ($redirectTo === $redirect->from) {
				abort(500, "Redirect loop detected");
			}

			// Check if any direct redirects
			if ($nextRedirect = self::getByFromMd5(md5($redirectTo))) {
				$depth += 1;
				return self::getRecursiveRedirect($nextRedirect, $maxDepth, $visited, $depth);
			}
		}

		// Check if regex loops back to self
		if ($redirect->is_regex && preg_match('#' . $redirect->from . '#', $redirect->to)) {
			abort(500, "Redirect loop detected");
		}

		return $redirect;
	}
}
