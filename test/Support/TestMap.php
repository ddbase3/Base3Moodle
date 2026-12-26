<?php declare(strict_types=1);

namespace Base3\Base3Moodle\Test\Support;

class TestMap implements \Base3\CoreFoundation\Api\IClassMap {
	public array $registry = [];
	public array $names = [];
	public function instantiate(string $class) { return null; }
	public function instantiateWith(string $class, array $arguments = []) { return null; }
	public function generate($regenerate = false): void {}
	public function getApps() { return []; }

	/** Lists interface keys indexed in this explicit test registry. */
	public function getInterfaces(): array {
		$names = array_keys($this->registry);
		sort($names, SORT_STRING);
		return $names;
	}

	/** Lists unique registered classes without creating new instances. */
	public function getClassesByInterface(string $interface): array {
		if (!interface_exists($interface)) return [];
		$classes = [];
		foreach ($this->registry[$interface] ?? [] as $instance) {
			if ($instance instanceof $interface) $classes[] = $instance::class;
		}
		return array_values(array_unique($classes));
	}

	public function &getInstances(array $criteria = []) { $a=[]; return $a; }
	public function &getInstancesByInterface($interface) { $a = $this->registry[$interface] ?? []; return $a; }
	public function &getInstancesByAppInterface($app, $interface, $retry = false) { $a=[]; return $a; }
	public function &getInstanceByAppName($app, $name, $retry = false) { $a=null;return $a; }
	public function getClassByInterfaceName(string $interface, string $name): ?string { return null; }
	public function &getInstanceByInterfaceName($interface, $name, $retry = false) {
		if (isset($this->names[$name])) return $this->names[$name];
		$none = null;
		return $none;
	}
	public function &getInstanceByAppInterfaceName($app, $interface, $name, $retry = false) { $a=null;return $a; }
	public function getPlugins() { return []; }
}
