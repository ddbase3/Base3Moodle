<?php declare(strict_types=1);

namespace Base3\Base3Moodle\Test\Support;

use RuntimeException;

/** Isolated in-memory session for the shared authorization display smoke. */
final class SmokeAudienceSession implements \Base3\CoreFoundation\Session\Api\ISession {
	private array $data = [];
	private bool $active = true;
	private bool $destroyed = false;
	private int $scopeDepth = 0;
	public function started(): bool { return $this->active; }
	public function getId(): string { return $this->destroyed ? '' : 'test-session'; }
	public function start(): bool { if ($this->destroyed) return false; return $this->active = true; }
	public function release(): bool {
		if ($this->scopeDepth > 0) throw new RuntimeException('Cannot release a scoped test session.');
		$this->active = false;
		return true;
	}
	public function withSession(callable $work): mixed {
		$wasActive = $this->started();
		if (!$this->start()) throw new RuntimeException('Test session was destroyed.');
		$this->scopeDepth++;
		try { return $work(); }
		finally {
			$this->scopeDepth--;
			if (!$wasActive) $this->release();
		}
	}
	public function destroy(): bool { if ($this->scopeDepth > 0) throw new RuntimeException('Cannot destroy a scoped test session.'); $this->data = []; $this->active = false; $this->destroyed = true; return true; }
	public function get(string $key, mixed $default = null): mixed { return $this->active ? ($this->data[$key] ?? $default) : $default; }
	public function set(string $key, mixed $value): void { if ($this->active) $this->data[$key] = $value; }
	public function has(string $key): bool { return $this->active && array_key_exists($key, $this->data); }
	public function remove(string $key): void { if ($this->active) unset($this->data[$key]); }
}
