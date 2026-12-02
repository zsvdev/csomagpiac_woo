<?php
/**
 * Egy Csomagpiac szállítási mód leírása.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Carriers;

defined( 'ABSPATH' ) || exit;

final class Carrier {

	public const KIND_HOME = 'home';

	public const KIND_POINT = 'point';

	public const KIND_LARGE = 'large';

	/**
	 * @param string          $method_id         WooCommerce shipping method ID (visszafelé kompatibilis).
	 * @param string          $handler           Csomagpiac szállítókód (dpd, mpl, foxpost, packeta, pannonxp; kivezetett: csomagpiac, sameday).
	 * @param string          $kind              home | point | large
	 * @param string          $label             A szállító neve (admin és pénztár).
	 * @param string          $default_title     A pénztárban megjelenő alapértelmezett név.
	 * @param string|null     $service           Az API szolgáltatás neve (pl. foxpost_csomagpont, garantalt_futar).
	 * @param string|null     $service_value     Fix szolgáltatásérték (garantált futárnál a szállító).
	 * @param array<int, int> $point_types       Elfogadott csomagpont-típusok (locations typeId).
	 * @param string|null     $automata          Automatából feladás opció: mpl | sameday | null
	 * @param bool            $single_package    Csak egy csomag adható fel.
	 * @param string          $legacy_suffix     Az 1.x súly/kosárérték sáv optionök utótagja (migrációhoz).
	 * @param string|null     $requires_service  Ennek a szolgáltatásnak engedélyezve kell lennie a fiókban.
	 * @param bool            $retired           Kivezetett mód: nem választható (zóna, pénztár), de a vele
	 *                                           leadott régi rendelések küldeményei továbbra is kezelhetők.
	 * @param string|null     $parcel_rules      A kézbesítési mód csomagkorlátai (súly, méret, érték, utánvét, csomagszám),
	 *                                           az automata-feladás beállítás leírásában jelenik meg.
	 * @param bool            $foreign           Csak külföldi címre szállít (Packeta): a csomagpontok a célország szerint
	 *                                           szűrve jelennek meg, magyar címre a mód nem választható.
	 */
	public function __construct(
		public readonly string $method_id,
		public readonly string $handler,
		public readonly string $kind,
		public readonly string $label,
		public readonly string $default_title,
		public readonly ?string $service = null,
		public readonly ?string $service_value = null,
		public readonly array $point_types = array(),
		public readonly ?string $automata = null,
		public readonly bool $single_package = false,
		public readonly string $legacy_suffix = '',
		public readonly ?string $requires_service = null,
		public readonly bool $retired = false,
		public readonly ?string $parcel_rules = null,
		public readonly bool $foreign = false,
	) {}

	public function is_foreign(): bool {
		return $this->foreign;
	}

	public function is_retired(): bool {
		return $this->retired;
	}

	public function is_point(): bool {
		return self::KIND_POINT === $this->kind;
	}

	public function is_large(): bool {
		return self::KIND_LARGE === $this->kind;
	}

	public function is_home(): bool {
		return self::KIND_HOME === $this->kind;
	}

	/**
	 * Az automata-feladás beállítás kulcsa a method beállításaiban és a rendelés meta neve (1.x kompatibilis).
	 */
	public function automata_setting_key(): ?string {
		return null === $this->automata ? null : $this->automata . '_feladas_automata';
	}

	public function automata_meta_key(): ?string {
		return null === $this->automata ? null : '_csp_' . $this->automata . '_automata_feladas';
	}
}
