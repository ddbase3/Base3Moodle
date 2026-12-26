<?php declare(strict_types=1);

namespace Base3\Base3Moodle\Test\Support;

use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\Language\SingleLang\SingleLang;
use Base3\Core\MvcView;

/** Real shared view with a fixed test language, including the owning module bricks. */
final class SmokeTemplateRenderer extends MvcView {

	public function __construct() {
		parent::__construct(new SingleLang(new ArrayConfiguration(['language' => ['main' => 'en']])));
	}
}
