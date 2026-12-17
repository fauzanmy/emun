<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Libraries\SiteAssets\SiteAssetException;
use App\Libraries\SiteAssets\SiteAssetManager;
use App\Libraries\Images\ImageProcessingSettings;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;

class SettingsController extends BaseController
{
	/** Group => permission required to view and save it. */
	private const GROUPS = [
		'general'      => 'settings.general',
		'registration' => 'settings.registration',
		'footer'       => 'settings.general',
		'social'       => 'settings.general',
		'homepage'     => 'settings.general',
		'seo'          => 'settings.general',
		'analytics'    => 'settings.analytics',
		'images'       => 'settings.images',
	];

	/** Group => setting keys (mostly namespace Site.*; Images uses ImageProcessingSettings). */
	private const KEYS = [
		'general'      => ['siteTitle', 'siteTagline', 'siteDesc', 'siteLogo', 'siteFavicon', 'contactEmail'],
		'registration' => ['enableRegistration'],
		'footer'       => ['footerInfo', 'copyrightText'],
		'social'       => [
			'socialFacebook', 'socialInstagram', 'socialTwitter', 'socialYoutube', 'socialLinkedin',
			'socialThreads', 'socialTiktok', 'socialWhatsApp', 'socialTelegram',
		],
		'homepage'     => ['showRecentItems', 'recentItems', 'showCollections', 'showSearchForm'],
		'seo'          => ['ogImage', 'allowIndexing'],
		'analytics'    => ['trackingCode'],
		'images'       => [],
	];

	/** Group => asset keys that can be reset to the theme default. */
	private const RESETTABLE = [
		'general' => ['siteLogo', 'siteFavicon'],
		'seo'     => ['ogImage'],
	];

	public function index()
	{
		$groups = $this->allowedGroups();
		$values = [];

		foreach ($groups as $group) {
			foreach (self::KEYS[$group] as $key) {
				$values[$key] = setting('Site.' . $key);
			}
		}

		$manager = new SiteAssetManager();
		$favicon = $manager->faviconUrls();

		return view('dashboard/settings/index', [
			'title'    => 'Settings',
			'subtitle' => 'Site configuration',
			'groups'   => $groups,
			'values'   => $values,
			'imageSettings' => in_array('images', $groups, true) ? (new ImageProcessingSettings())->all() : [],
			'assets'   => [
				'siteLogo'    => ['url' => $manager->url('siteLogo'), 'custom' => $manager->hasCustom('siteLogo')],
				'siteFavicon' => [
					'url'    => $favicon['favicon-32x32.png'] ?? reset($favicon),
					'custom' => $manager->hasCustom('siteFavicon'),
				],
				'ogImage'     => ['url' => $manager->url('ogImage'), 'custom' => $manager->hasCustom('ogImage')],
			],
		]);
	}

	public function save(string $group)
	{
		if (! isset(self::GROUPS[$group])) {
			throw PageNotFoundException::forPageNotFound();
		}

		if (! auth()->user()->can(self::GROUPS[$group])) {
			return $this->done($group, 'error', 'You do not have permission to change these settings.');
		}

		$reset = (string) $this->request->getPost('reset_asset');

		if ($reset !== '') {
			return $this->resetAsset($group, $reset);
		}

		return match ($group) {
			'general'      => $this->saveGeneral(),
			'registration' => $this->saveRegistration(),
			'footer'       => $this->saveFooter(),
			'social'       => $this->saveSocial(),
			'homepage'     => $this->saveHomepage(),
			'seo'          => $this->saveSeo(),
			'analytics'    => $this->saveAnalytics(),
			'images'       => $this->saveImages(),
		};
	}

	// ------------------------------------------------------------------
	// Groups
	// ------------------------------------------------------------------

	private function saveGeneral(): RedirectResponse
	{
		$rules = [
			'siteTitle'    => 'required|string|min_length[3]|max_length[100]',
			'siteTagline'  => 'permit_empty|string|max_length[255]',
			'siteDesc'     => 'permit_empty|string|max_length[500]',
			'contactEmail' => 'permit_empty|valid_email|max_length[254]',
		];

		if (! $this->validate($rules)) {
			return $this->fail('general', $this->validator->getErrors());
		}

		$data    = $this->validator->getValidated();
		$manager = new SiteAssetManager();
		$oldLogo = (string) setting('Site.siteLogo');

		$newLogo    = null;
		$newFavicon = null;

		try {
			$logo = $this->request->getFile('siteLogo');

			if ($this->hasUpload($logo)) {
				$newLogo = $manager->storeLogo($logo);
			}

			$favicon = $this->request->getFile('siteFavicon');

			if ($this->hasUpload($favicon)) {
				$newFavicon = $manager->storeFavicon($favicon);
			}
		} catch (SiteAssetException $e) {
			if ($newLogo !== null) {
				$manager->remove('siteLogo', $newLogo);
			}

			return $this->fail('general', ['upload' => $e->getMessage()]);
		}

		$values = [
			'siteTitle'    => trim($data['siteTitle']),
			'siteTagline'  => trim($data['siteTagline'] ?? ''),
			'siteDesc'     => trim($data['siteDesc'] ?? ''),
			'contactEmail' => trim($data['contactEmail'] ?? ''),
		];

		if ($newLogo !== null) {
			$values['siteLogo'] = $newLogo;
		}

		if ($newFavicon !== null) {
			$values['siteFavicon'] = $newFavicon;
		}

		$this->persist($values);

		if ($newLogo !== null) {
			$manager->remove('siteLogo', $oldLogo);
		}

		return $this->done('general', 'success', 'General settings updated successfully.');
	}

	private function saveRegistration(): RedirectResponse
	{
		$enabled = $this->flag('enableRegistration');

		$this->persist(['enableRegistration' => $enabled]);

		// Shield's own views (e.g. the "Register" link on the login page)
		// read Auth.allowRegistration, so keep it in sync.
		setting()->set('Auth.allowRegistration', $enabled);

		return $this->done('registration', 'success', 'Registration settings updated successfully.');
	}

	private function saveFooter(): RedirectResponse
	{
		$rules = [
			'footerInfo'    => 'permit_empty|string|max_length[2000]',
			'copyrightText' => 'permit_empty|string|max_length[255]',
		];

		if (! $this->validate($rules)) {
			return $this->fail('footer', $this->validator->getErrors());
		}

		$data = $this->validator->getValidated();

		$this->persist([
			'footerInfo'    => trim($data['footerInfo'] ?? ''),
			'copyrightText' => trim($data['copyrightText'] ?? ''),
		]);

		return $this->done('footer', 'success', 'Footer settings updated successfully.');
	}

	private function saveSocial(): RedirectResponse
	{
		$rules = [];

		foreach (self::KEYS['social'] as $key) {
			// https only: rejects javascript:, data:, http: and relative values.
			$rules[$key] = 'permit_empty|max_length[500]|valid_url_strict[https]';
		}

		if (! $this->validate($rules)) {
			return $this->fail('social', $this->validator->getErrors());
		}

		$data   = $this->validator->getValidated();
		$values = [];

		foreach (self::KEYS['social'] as $key) {
			$values[$key] = trim($data[$key] ?? '');
		}

		$this->persist($values);

		return $this->done('social', 'success', 'Social media settings updated successfully.');
	}

	private function saveHomepage(): RedirectResponse
	{
		$rules = [
			'recentItems' => 'required|is_natural_no_zero|less_than_equal_to[50]',
		];

		if (! $this->validate($rules)) {
			return $this->fail('homepage', $this->validator->getErrors());
		}

		$data = $this->validator->getValidated();

		$this->persist([
			'showRecentItems' => $this->flag('showRecentItems'),
			'recentItems'     => (int) $data['recentItems'],
			'showCollections' => $this->flag('showCollections'),
			'showSearchForm'  => $this->flag('showSearchForm'),
		]);

		return $this->done('homepage', 'success', 'Homepage settings updated successfully.');
	}

	private function saveSeo(): RedirectResponse
	{
		$manager = new SiteAssetManager();
		$oldOg   = (string) setting('Site.ogImage');
		$newOg   = null;

		try {
			$file = $this->request->getFile('ogImage');

			if ($this->hasUpload($file)) {
				$newOg = $manager->storeOgImage($file);
			}
		} catch (SiteAssetException $e) {
			return $this->fail('seo', ['upload' => $e->getMessage()]);
		}

		$values = ['allowIndexing' => $this->flag('allowIndexing')];

		if ($newOg !== null) {
			$values['ogImage'] = $newOg;
		}

		$this->persist($values);

		if ($newOg !== null) {
			$manager->remove('ogImage', $oldOg);
		}

		return $this->done('seo', 'success', 'SEO settings updated successfully.');
	}

	private function saveImages(): RedirectResponse
	{
		$rules = [
			'webpQuality' => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[100]',
			'jpegQuality' => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[100]',
			'smallWidth' => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[4096]',
			'smallHeight' => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[4096]',
			'mediumWidth' => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[4096]',
			'mediumHeight' => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[4096]',
			'largeWidth' => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[4096]',
			'largeHeight' => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[4096]',
		];

		if (! $this->validate($rules)) {
			return $this->fail('images', $this->validator->getErrors());
		}

		$data = $this->validator->getValidated();
		$settings = new ImageProcessingSettings();
		$current = $settings->all();

		$current['quality'] = [
			'webp' => (int) $data['webpQuality'],
			'jpeg' => (int) $data['jpegQuality'],
		];
		$current['variants']['small']['enabled'] = $this->flag('smallEnabled');
		$current['variants']['medium']['enabled'] = $this->flag('mediumEnabled');
		$current['variants']['large']['enabled'] = $this->flag('largeEnabled');
		foreach (['small', 'medium', 'large'] as $variant) {
			$current['variants'][$variant]['width'] = (int) $data[$variant . 'Width'];
			$current['variants'][$variant]['height'] = (int) $data[$variant . 'Height'];
		}
		$current['sharpen'] = $this->flag('imageSharpen');

		$settings->save([
			'quality' => $current['quality'],
			'variants' => $current['variants'],
			'sharpen' => $current['sharpen'],
		]);

		return $this->done('images', 'success', 'Image settings updated successfully.');
	}

	private function saveAnalytics(): RedirectResponse
	{
		$rules = [
			'trackingCode' => 'permit_empty|string|max_length[10000]',
		];

		if (! $this->validate($rules)) {
			return $this->fail('analytics', $this->validator->getErrors());
		}

		$data = $this->validator->getValidated();
		$code = trim(str_replace("\0", '', (string) ($data['trackingCode'] ?? '')));

		// Same rule as site_tracking_code(): nothing that can break out of <head>.
		if (preg_match('~<\?|</?(?:html|head|body)\b~i', $code) === 1) {
			return $this->fail('analytics', [
				'trackingCode' => 'Tracking code must not contain <html>, <head>, <body> or PHP tags.',
			]);
		}

		$this->persist(['trackingCode' => $code]);

		log_message('notice', 'Tracking code updated by user #{id}.', ['id' => auth()->id()]);

		return $this->done('analytics', 'success', 'Analytics settings updated successfully.');
	}

	// ------------------------------------------------------------------
	// Reset asset to theme default
	// ------------------------------------------------------------------

	private function resetAsset(string $group, string $key): RedirectResponse
	{
		if (! in_array($key, self::RESETTABLE[$group] ?? [], true)) {
			return $this->done($group, 'error', 'This asset cannot be reset.');
		}

		$manager = new SiteAssetManager();
		$old     = (string) setting('Site.' . $key);

		// forget() removes the stored row, so Config\Site (empty = theme default) applies.
		setting()->forget('Site.' . $key);
		$manager->remove($key, $old);

		return $this->done($group, 'success', 'Asset restored to the theme default.');
	}

	// ------------------------------------------------------------------
	// Helpers
	// ------------------------------------------------------------------

	/**
	 * @return list<string>
	 */
	private function allowedGroups(): array
	{
		$user = auth()->user();

		return array_keys(array_filter(
			self::GROUPS,
			static fn (string $permission): bool => $user->can($permission)
		));
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function persist(array $values): void
	{
		foreach ($values as $key => $value) {
			setting()->set('Site.' . $key, $value);
		}
	}

	private function flag(string $name): bool
	{
		return $this->request->getPost($name) === '1';
	}

	private function hasUpload(?UploadedFile $file): bool
	{
		return $file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE;
	}

	private function done(string $group, string $type, string $message): RedirectResponse
	{
		return redirect()
			->to(url_to('dashboard.settings.index') . '#' . $group)
			->with($type, $message);
	}

	/**
	 * @param array<string, string> $errors
	 */
	private function fail(string $group, array $errors): RedirectResponse
	{
		return redirect()
			->to(url_to('dashboard.settings.index') . '#' . $group)
			->withInput()
			->with('errors', $errors);
	}
}