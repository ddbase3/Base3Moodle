<?php declare(strict_types=1);

ob_start();

/** Run without Moodle: php modules/Base3Moodle/test/Authorization/MoodleAuthorizationSmokeTest.php */

use Base3\Base3Moodle\Test\Support\TestMap;
use Base3\Base3Moodle\Test\Support\TestSettingsStore;
use Base3\Base3Moodle\Test\Support\SmokeMoodleDatabase;
use Base3\Base3Moodle\Test\Support\SmokeTemplateRenderer;
use Base3\Base3Moodle\Test\Support\SmokeAudienceSession;

$modules = dirname(__DIR__, 3);
spl_autoload_register(static function(string $class) use ($modules): void {
	$parts = explode('\\', ltrim($class, '\\'), 3);
	if (($parts[0] ?? '') !== 'Base3' || !isset($parts[1], $parts[2])) return;
	$path = $modules . '/' . $parts[1] . '/src/' . str_replace('\\', '/', $parts[2]) . '.php';
	if (is_file($path)) require_once $path;
});

foreach (['context', 'context_system', 'TestMap', 'TestSettingsStore', 'SmokeMoodleDatabase', 'SmokeTemplateRenderer', 'SmokeAudienceSession'] as $fixture) {
	require_once __DIR__ . '/../Support/' . $fixture . '.php';
}


const SITEID = 1;
const IGNORE_MISSING = false;


function isloggedin(): bool { return $GLOBALS['loggedin']; }
function isguestuser(): bool { return !$GLOBALS['loggedin']; }
function is_siteadmin(int $id = 0): bool { return $GLOBALS['siteAdmin'] && ($id === 0 || $id === 42); }
function fullname(object $user): string { return (string)$user->firstname . ' ' . (string)$user->lastname; }
function current_language(): string { return 'en'; }
function get_user_roles(context $context, int $userId = 0, bool $includeParents = true): array {
	$GLOBALS['roleCalls'][] = [$context->id, $userId, $includeParents];
	return $userId === 42 ? [(object)['roleid' => 7, 'id' => 1001, 'name' => 'Manager', 'shortname' => 'manager']] : [];
}
function has_capability(string $capability, context $context): bool { return $capability === 'moodle/course:view' && $context->id === 77; }
function groups_get_user_groups(int $courseId, int $userId): array { return [[]]; }
function groups_get_group(int $groupId, string $fields = '*') { return $groupId === 20 ? (object)['id' => 20, 'courseid' => 5] : false; }
function groups_is_member(int $groupId, int $userId): bool { return $groupId === 20 && $userId === 42; }



function check(bool $condition, string $message): void {
	if (!$condition) throw new RuntimeException('FAIL: ' . $message);
	echo 'PASS: ', $message, PHP_EOL;
}

$USER = (object)['id' => 42, 'username' => 'maintainer', 'firstname' => 'Moodle', 'lastname' => 'Tester',
	'deleted' => 0, 'email' => 'maintainer@example.org', 'lang' => 'en'];
$COURSE = (object)['id' => SITEID];
$GLOBALS['loggedin'] = true;
$GLOBALS['siteAdmin'] = true;
$GLOBALS['roleCalls'] = [];
$map = new TestMap();
foreach ([
	new \Base3\Core\Usermanager\Criterion\Base3AnonymousCriterion(),
	new \Base3\Core\Usermanager\Criterion\Base3AuthenticatedCriterion(),
	new \Base3\Core\Usermanager\Criterion\Base3UserIdCriterion(),
	new \Base3\Core\Usermanager\Criterion\Base3UserIdentityCriterion(),
	new \Base3\Base3Moodle\Criterion\MoodleRoleCriterion(),
	new \Base3\Base3Moodle\Criterion\MoodleCourseGroupCriterion(),
	new \Base3\Base3Moodle\Criterion\MoodleSiteAdministratorCriterion()
] as $criterion) $map->names[$criterion::getName()] = $criterion;
$map->registry[\Base3\CoreFoundation\Usermanager\Api\IUserCriterion::class] = array_values($map->names);
$map->registry[\Base3\CoreFoundation\Usermanager\Api\IGroup::class] = [
	new \Base3\Core\Usermanager\Definition\Base3AnonymousGroup(), new \Base3\Core\Usermanager\Definition\Base3AuthenticatedGroup(),
	new \Base3\Base3Moodle\Group\MoodleAdministrationGroup(), new \Base3\Base3MoodleLab\Group\MoodleLabDevelopmentGroup()
];
$map->registry[\Base3\CoreFoundation\Authorization\Api\IFeature::class] = [new \Base3\ClientStack\GlobalChatbotLauncher\GlobalChatbotLauncherFeature(new \Base3\Core\Translation\NoTranslation\NoTranslation())];
check(in_array(\Base3\CoreFoundation\Usermanager\Api\IGroup::class, $map->getInterfaces(), true), 'Fixture lists registered group interface');
check(
	in_array(\Base3\Core\Usermanager\Definition\Base3AuthenticatedGroup::class, $map->getClassesByInterface(\Base3\CoreFoundation\Usermanager\Api\IGroup::class), true),
	'Fixture lists registered group classes without instantiation'
);
check($map->getClassesByInterface('MissingFixtureInterface') === [], 'Fixture has no implementations for an unknown interface');
check(!class_exists(\Base3\Base3Moodle\Group\MoodleAnonymousGroup::class)
	&& !class_exists(\Base3\Base3Moodle\Group\MoodleAuthenticatedGroup::class),
	'Moodle reuses the canonical Framework anonymous and authenticated groups');
$evaluator = new \Base3\Core\Usermanager\UserCriterionEvaluator($map);
$store = new TestSettingsStore();
$features = new \Base3\Base3Moodle\Service\MoodleFeatureConfiguration($store, $evaluator, $map);
$groups = new \Base3\Base3Moodle\Service\MoodleGroupConfiguration($store, $map, $evaluator, $features);
$users = new \Base3\Base3Moodle\Adapter\MoodleUsermanager($groups, $evaluator);
$service = new \Base3\Base3Moodle\Authorization\MoodleAuthorizationService($users, $map, $evaluator, $features);
$checkFeature = new \Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest('moodle', \Base3\CoreFoundation\Usermanager\Permission::for('feature', 'globalchatbotlauncherfeature'));
check($service->decide($checkFeature)->isAllowed(), 'Global launcher default audience allows an authenticated Moodle user');
check(in_array('authenticated', array_map(static fn($g) => $g->name, $users->getGroups()), true), 'native authenticated group is discovered through IGroup');
check(in_array('administration', array_map(static fn($g) => $g->name, $users->getGroups()), true), 'site administrator criterion resolves through native Moodle');
check(!in_array('development', array_map(static fn($g) => $g->name, $users->getGroups()), true), 'site administrator is not automatically a developer');
$editor = new \Base3\Base3Moodle\Service\MoodleAudienceEditor($map, $evaluator);
$expr = $editor->parse([
	['kind' => 'role', 'value' => '7'],
	['kind' => 'group', 'value' => 'development']
], ['development']);
check($expr['any'][0]['criterion'] === 'moodlerolecriterion', 'Moodle feature roles use native role criterion');
check($evaluator->matches($users->getUser(), $expr, ['authenticated']), 'native role criterion matches user');
check($evaluator->matches($users->getUser(), ['criterion' => 'moodlecoursegroupcriterion', 'config' => ['course_id' => 5, 'group_id' => 20]]), 'course group criterion delegates to Moodle');
check(!$evaluator->matches($users->getUser(), ['criterion' => 'moodlecoursegroupcriterion', 'config' => ['course_id' => 6, 'group_id' => 20]]), 'foreign course group cannot match');
$features->replaceAll(['globalchatbotlauncherfeature' => []], array_map(static fn($g): string => $g->name, $groups->getGroups()));
check(!$service->decide($checkFeature)->isAllowed(), 'explicitly empty feature audience denies shared launcher');
$native = new \Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest('moodle', \Base3\CoreFoundation\Usermanager\Permission::for('moodle','moodle/course:view'),
	new \Base3\CoreFoundation\Authorization\Dto\ResourceReference('moodle','context_id',77));
check($service->decide($native)->isAllowed(), 'native Moodle capabilities resolved against explicit context');
$invalid = new \Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest('moodle', \Base3\CoreFoundation\Usermanager\Permission::for('moodle','moodle/course:view'),
	new \Base3\CoreFoundation\Authorization\Dto\ResourceReference('moodle','context_id',10000));
check(!$service->decide($invalid)->isAllowed(), 'unknown Moodle contexts fail closed');
$spoof = new \Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest('moodle', \Base3\CoreFoundation\Usermanager\Permission::for('moodle','moodle/course:view'), null,
	new \Base3\CoreFoundation\Authorization\Dto\SubjectReference('moodle','user',41));
check(!$service->decide($spoof)->isAllowed(), 'client-selected subject denied');
check(!$service->decide(new \Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest('foreign', \Base3\CoreFoundation\Usermanager\Permission::for('system','admin')))->isAllowed(), 'unknown authority denied');
$batch = $service->decideMany(['allowed' => $native, 13 => $invalid]);
check(array_keys($batch) === ['allowed',13] && $batch['allowed']->isAllowed() && !$batch[13]->isAllowed(), 'batched decisions preserve keys');
$groups->create('marketing', 'Marketing team');
check(in_array('marketing', array_map(static fn($g) => $g->name, $groups->getGroups()), true), 'custom group appears in canonical catalog');
$features->replaceAll(['globalchatbotlauncherfeature' => ['group' => 'marketing']], array_map(static fn($g) => $g->name, $groups->getGroups()));
try { $groups->remove('marketing'); throw new RuntimeException('Missing reference enforcement.'); }
catch (InvalidArgumentException) { echo "PASS: referenced groups cannot be removed\n"; }
check($store->saves === 3, 'feature and group updates use one native-backed dataset write each');
// An explicit native role criterion grants the BASE3 development group. The role does
// not turn a user into a Moodle administrator, and UI visibility is not a permission grant.
$groups->replaceAll(['development' => ['criterion' => 'moodlerolecriterion', 'config' => ['role_ids' => [7]]]]);
$GLOBALS['siteAdmin'] = false;
$roleMatchedUsermanager = new \Base3\Base3Moodle\Adapter\MoodleUsermanager($groups, $evaluator);
$roleMatchedAuthorization = new \Base3\Base3Moodle\Authorization\MoodleAuthorizationService($roleMatchedUsermanager, $map, $evaluator, $features);
check(in_array('development', array_map(static fn($group): string => $group->name, $roleMatchedUsermanager->getGroups()), true),
    'Moodle native role can explicitly grant BASE3 development membership');
check(!$roleMatchedAuthorization->decide(new \Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest('moodle', \Base3\CoreFoundation\Usermanager\Permission::for('system', 'admin')))->isAllowed(),
    'BASE3 development membership does not bypass native Moodle administrator rights');
$features->replaceAll(['globalchatbotlauncherfeature' => ['group' => 'development']],
    array_map(static fn($group): string => $group->name, $groups->getGroups()));
check($roleMatchedAuthorization->decide($checkFeature)->isAllowed(),
    'Feature audience can reference the explicitly granted development group');
check($store->saves === 5, 'role-group and feature audience assignments each persist as one host settings write');
echo "MoodleAuthorizationSmokeTest OK.\n";

// Host administration adapter and the exact shared ClientStack template contracts.
$DB = new SmokeMoodleDatabase();
$nonDeveloperGroups = new \Base3\Base3Moodle\Service\MoodleGroupConfiguration(
	new TestSettingsStore(), $map, $evaluator, $features
);
$nonDeveloperUsers = new \Base3\Base3Moodle\Adapter\MoodleUsermanager($nonDeveloperGroups, $evaluator);
$nonDeveloperAuthorization = new \Base3\Base3Moodle\Authorization\MoodleAuthorizationService(
	$nonDeveloperUsers, $map, $evaluator, $features
);
$forbidden = new \Base3\Base3Moodle\Authorization\MoodleAudienceAdministrationService(
	$nonDeveloperAuthorization, $nonDeveloperUsers, $nonDeveloperGroups, $features, $editor, $map
);
$GLOBALS['siteAdmin'] = true;
try { $forbidden->getGroupView(); throw new RuntimeException('Missing BASE3 development guard.'); }
catch (RuntimeException $error) {
	check($error->getMessage() === 'BASE3 development membership is required.', 'site administrator without development membership cannot inspect groups');
}
$GLOBALS['siteAdmin'] = false;
$admin = new \Base3\Base3Moodle\Authorization\MoodleAudienceAdministrationService(
	$roleMatchedAuthorization, $roleMatchedUsermanager, $groups, $features, $editor, $map
);
try { $admin->replaceFeatureRules(['globalchatbotlauncherfeature' => []]); throw new RuntimeException('Missing Moodle administrator guard.'); }
catch (RuntimeException $error) {
	check($error->getMessage() === 'Moodle site administration is required.', 'developer without native Moodle administration cannot save features');
}
$GLOBALS['siteAdmin'] = true;
$admin->assertCanAdminister();
check($admin instanceof \Base3\UiFoundation\Api\IAuthorizationAudienceAdministrationService, 'Moodle uses unchanged UiFoundation administration contract');
$groupView = $admin->getGroupView();
$groupRows = array_column($groupView['entries'], null, 'name');
check(isset($groupRows['development']) && $groupRows['development']['codeCriteria'] !== []
	&& $groupRows['development']['source'] === 'code' && $groupRows['development']['editable'], 'existing code-owned group criteria remain visible and separate');
check(($groupView['defaultGroup'] ?? null) === ''
	&& ($groupView['roleOptions'][0] ?? null) === ['id' => 7, 'label' => 'manager']
	&& isset($groupView['criterionOptions'][0]['schema']), 'group data uses shared template shape with Moodle role IDs and criterion schemas');
$featureView = $admin->getFeatureView();
check(($featureView['rows'][0]['name'] ?? null) === 'globalchatbotlauncherfeature'
	&& ($featureView['rows'][0]['rules'][0]['value'] ?? null) === 'development'
	&& in_array('marketing', $featureView['groups'], true), 'feature data uses shared template shape and preserves stored audiences');
$previousSaves = $store->saves;
try { $admin->replaceGroupRules(['authenticated' => []], ''); throw new RuntimeException('Protected group unexpectedly editable.'); }
catch (InvalidArgumentException) { check($store->saves === $previousSaves, 'locked code groups cannot be modified through shared form'); }
try { $admin->replaceFeatureRules(['made_up_feature' => []]); throw new RuntimeException('Unknown feature unexpectedly editable.'); }
catch (InvalidArgumentException) { check($store->saves === $previousSaves, 'unknown features cannot be modified through shared form'); }
try { $admin->replaceGroupRules([], 'development'); throw new RuntimeException('Privileged fallback unexpectedly accepted.'); }
catch (InvalidArgumentException) { check($store->saves === $previousSaves, 'privileged groups cannot become the fallback'); }
$admin->replaceGroupRules([
	'development' => [['kind' => 'role', 'value' => '7']],
	'administration' => [], 'marketing' => []
], 'marketing');
check($store->saves === $previousSaves + 1 && $groups->getDefaultGroup() === 'marketing'
	&& $groups->getEntries()[0]['source'] === 'code', 'group form persists all editable criteria and nonprivileged fallback in one settings write');
check($groupRows['development']['codeCriteria'] === (new \Base3\Base3MoodleLab\Group\MoodleLabDevelopmentGroup())->getCriteria(),
	'fixed source-owned development criteria are unchanged by edited rules');
try { $admin->removeGroup('marketing'); throw new RuntimeException('Fallback group unexpectedly removed.'); }
catch (InvalidArgumentException) { check($groups->getDefaultGroup() === 'marketing', 'configured fallback group cannot be deleted'); }
$originalUser = $USER;
$USER = (object)['id' => 99, 'username' => 'member', 'firstname' => 'Ordinary', 'lastname' => 'Member',
	'deleted' => 0, 'email' => 'member@example.org', 'lang' => 'en'];
$GLOBALS['siteAdmin'] = false;
$memberGroups = (new \Base3\Base3Moodle\Adapter\MoodleUsermanager($groups, $evaluator))->getGroups();
check(in_array('marketing', array_map(static fn($group): string => $group->name, $memberGroups), true)
	&& !in_array('development', array_map(static fn($group): string => $group->name, $memberGroups), true),
	'nonprivileged fallback applies only to authenticated users without specific group matches');
$USER = $originalUser;
$GLOBALS['siteAdmin'] = true;
$previousSaves = $store->saves;
$admin->replaceFeatureRules(['globalchatbotlauncherfeature' => [['kind' => 'group', 'value' => 'development']]]);
check($store->saves === $previousSaves + 1 && $features->getAudience(new \Base3\ClientStack\GlobalChatbotLauncher\GlobalChatbotLauncherFeature(new \Base3\Core\Translation\NoTranslation\NoTranslation())) === ['any' => [['group' => 'development']]],
	'feature edits use the existing persisted audience schema and one settings write');
check(\Base3\ClientStack\Display\AuthorizationGroupsDisplay::getName() === 'authorizationgroupsdisplay'
	&& \Base3\ClientStack\Display\AuthorizationFeaturesDisplay::getName() === 'authorizationfeaturesdisplay',
	'both shared ClientStack display classes are used unchanged');
// Discover the real protected settings features before creating the display authority.
$translation = new \Base3\Core\Translation\NoTranslation\NoTranslation();
$map->registry[\Base3\CoreFoundation\Authorization\Api\IFeature::class][] = new \Base3\ClientStack\SettingsTab\AuthorizationgroupsSettingsTab($translation, $service);
$map->registry[\Base3\CoreFoundation\Authorization\Api\IFeature::class][] = new \Base3\ClientStack\SettingsTab\AuthorizationfeaturesSettingsTab($translation, $service);
$displayAuthorization = new \Base3\Base3Moodle\Authorization\MoodleAuthorizationService(
	$roleMatchedUsermanager, $map, $evaluator, $features
);
$session = new SmokeAudienceSession();
$links = new \Base3\Core\LinkTarget\Standard\StandardLinkTargetService();
$assets = new \Base3\Core\BaseAssetResolver();
$renderGroups = static function() use ($displayAuthorization, $admin, $session, $links, $assets): string {
	http_response_code(200);
	return (new \Base3\ClientStack\Display\AuthorizationGroupsDisplay(
		$displayAuthorization, $admin, \Base3\Core\Request::fromGlobals(), $session, new SmokeTemplateRenderer(), $links, $assets
	))->getOutput('html', true);
};
$renderFeatures = static function() use ($displayAuthorization, $admin, $session, $links, $assets): string {
	http_response_code(200);
	return (new \Base3\ClientStack\Display\AuthorizationFeaturesDisplay(
		$displayAuthorization, $admin, \Base3\Core\Request::fromGlobals(), $session, new SmokeTemplateRenderer(), $links, $assets
	))->getOutput('html', true);
};
$_GET = [];
$_POST = [];
$groupHtml = $renderGroups();
check(http_response_code() === 200 && str_contains($groupHtml, 'data-base3-display="authorizationgroupsdisplay"')
	&& str_contains($groupHtml, 'marketing') && str_contains($groupHtml, 'data-group-rows'),
	'common groups grid renders current Moodle groups with shared controls');
$_POST = ['base3_group_action' => 'fallback_form', 'base3_group_csrf' => $session->get('authorization.groups.csrf')];
$fallbackHtml = $renderGroups();
check(http_response_code() === 200 && str_contains($fallbackHtml, 'data-group-editor')
	&& str_contains($fallbackHtml, 'name="base3_default_group"') && str_contains($fallbackHtml, 'name="base3_group_csrf"'),
	'common groups display renders the protected fallback dialog');
$_POST = [];
$featureHtml = $renderFeatures();
check(http_response_code() === 200 && str_contains($featureHtml, 'data-base3-display="authorizationfeaturesdisplay"')
	&& str_contains($featureHtml, 'globalchatbotlauncherfeature') && str_contains($featureHtml, 'data-feature-rows'),
	'common features grid renders persisted Moodle audiences');
$_POST = [
	'base3_feature_action' => 'edit', 'base3_feature_name' => 'globalchatbotlauncherfeature',
	'base3_feature_csrf' => $session->get('authorization.features.csrf')
];
$featureEditor = $renderFeatures();
check(http_response_code() === 200 && str_contains($featureEditor, 'data-feature-editor')
	&& str_contains($featureEditor, 'name="base3_feature_name" value="globalchatbotlauncherfeature"')
	&& str_contains($featureEditor, 'name="base3_feature_csrf"'),
	'common features display renders the selected Moodle audience editor');
$previousSaves = $store->saves;
$_POST = [
	'base3_feature_action' => 'save', 'base3_feature_name' => 'globalchatbotlauncherfeature',
	'base3_feature_csrf' => 'invalid',
	'base3_feature_rules' => ['globalchatbotlauncherfeature' => [['kind'=>'group', 'value'=>'development']]]
];
check($renderFeatures() === '' && http_response_code() === 403 && $store->saves === $previousSaves,
	'invalid CSRF token cannot save a Moodle feature audience');
$_POST['base3_feature_csrf'] = $session->get('authorization.features.csrf');
$before = array_column($admin->getFeatureView()['rows'], 'rules', 'name');
$saved = $renderFeatures();
$after = array_column($admin->getFeatureView()['rows'], 'rules', 'name');
check(http_response_code() === 200 && str_contains($saved, 'data-base3-display="authorizationfeaturesdisplay"')
	&& $store->saves === $previousSaves + 1 && $after === $before,
	'selected Moodle feature save preserves all other audiences');
$_POST = [];
echo "Moodle shared administration contract and templates OK.\n";

// A native Moodle site administrator with the exact project bootstrap login must
// be able to open the shared Features tab without a preexisting audience override.
$bootstrapStore = new TestSettingsStore();
$bootstrapFeatures = new \Base3\Base3Moodle\Service\MoodleFeatureConfiguration($bootstrapStore, $evaluator, $map);
$bootstrapGroups = new \Base3\Base3Moodle\Service\MoodleGroupConfiguration($bootstrapStore, $map, $evaluator, $bootstrapFeatures);
$bootstrapUsers = new \Base3\Base3Moodle\Adapter\MoodleUsermanager($bootstrapGroups, $evaluator);
$bootstrapAuthorization = new \Base3\Base3Moodle\Authorization\MoodleAuthorizationService(
	$bootstrapUsers, $map, $evaluator, $bootstrapFeatures
);
$USER = clone $originalUser;
$USER->username = 'admin';
$GLOBALS['siteAdmin'] = true;
check(in_array('development', array_map(static fn($group): string => $group->name, $bootstrapUsers->getGroups()), true),
	'exact Moodle bootstrap login is a member of the BASE3 development group');
$featuresTab = new \Base3\ClientStack\SettingsTab\AuthorizationfeaturesSettingsTab(
	new \Base3\Core\Translation\NoTranslation\NoTranslation(), $bootstrapAuthorization
);
check($featuresTab->isVisible(), 'native Moodle administrator with fixed development membership sees the shared Features tab');
$USER = $originalUser;
ob_end_flush();
