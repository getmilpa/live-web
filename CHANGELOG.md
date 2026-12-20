# Changelog

## [0.1.1](https://github.com/getmilpa/live-web/compare/v0.34.4...v0.1.1) (2026-12-20)


### Features

* a component's styles and script travel with the component ([#46](https://github.com/getmilpa/live-web/issues/46)) ([6223e21](https://github.com/getmilpa/live-web/commit/6223e21a8832e1b27c10a6c22837507a14e31bd8))
* a component's words travel with the component ([#54](https://github.com/getmilpa/live-web/issues/54)) ([81e6085](https://github.com/getmilpa/live-web/commit/81e6085a1511f5f9462019569fb10dc254eac6cb))
* a dispatch effect and a remote field factory ([#28](https://github.com/getmilpa/live-web/issues/28)) ([d90dd4f](https://github.com/getmilpa/live-web/commit/d90dd4f62b751146499c0677c7e223f928b2706c))
* add PrimitivesHtmlRenderer for Dynamic UI v2 primitives and non-destructive keyed DOM morphing ([#101](https://github.com/getmilpa/live-web/issues/101)) ([6434b86](https://github.com/getmilpa/live-web/commit/6434b86be022f742b9adf200b06d7b2c258cdfa9))
* **code-block:** a compact variant, so a listed command still offers to be taken ([#69](https://github.com/getmilpa/live-web/issues/69)) ([0bb3b25](https://github.com/getmilpa/live-web/commit/0bb3b2553b86eb16da482305e3ad57dda467ebce))
* **components:** a code block is a component, and this package declares its own ([#62](https://github.com/getmilpa/live-web/issues/62)) ([2372e00](https://github.com/getmilpa/live-web/commit/2372e0066853213b8a84f68670e27e98dddda183))
* **components:** content, readable entries painted through their roles ([#85](https://github.com/getmilpa/live-web/issues/85)) ([6cc32aa](https://github.com/getmilpa/live-web/commit/6cc32aa1ff457cf756bff0db444fc1b80a7067ef))
* cross-component render effects — a handler declares that another component re-paints ([#26](https://github.com/getmilpa/live-web/issues/26)) ([575ad68](https://github.com/getmilpa/live-web/commit/575ad68e0785afc5e2ab86fb533bd1e08ab4991d))
* derived (computed) and persistent signals ([#32](https://github.com/getmilpa/live-web/issues/32)) ([614637b](https://github.com/getmilpa/live-web/commit/614637bac5e7b764f76e3d30a2142c539791286a))
* **design:** the app icon ships with the design assets, and its `<link>` has one author ([#60](https://github.com/getmilpa/live-web/issues/60)) ([42bce6f](https://github.com/getmilpa/live-web/commit/42bce6f30091f882bb3814da15edb9589485f8e5))
* **design:** the canon is called, not typed — one prefix in, the whole URL set out ([#73](https://github.com/getmilpa/live-web/issues/73)) ([9b88ff8](https://github.com/getmilpa/live-web/commit/9b88ff8b5fdbf66774fe4d047ed4e93ed19c3150))
* expose generic signed component actions ([#77](https://github.com/getmilpa/live-web/issues/77)) ([7df4b45](https://github.com/getmilpa/live-web/commit/7df4b45b37537c7d4a80087e1749c39918cfbe18))
* let server-owned forms opt out of browser storage ([ab8ad12](https://github.com/getmilpa/live-web/commit/ab8ad12b8733c40d48ef2921878b278a75442dbd))
* let server-owned forms opt out of browser storage ([cb60293](https://github.com/getmilpa/live-web/commit/cb60293c424cf797f8d0e4cc718cd8c7f9d8cda7))
* **live-web:** wire component scoping attrs, StateMachine remote actions, ActionContract invokes, and remote JS fixes ([#97](https://github.com/getmilpa/live-web/issues/97)) ([ae228c2](https://github.com/getmilpa/live-web/commit/ae228c2deb781af950c5d2282c0a6be6a51a6a85))
* milpa/live-web initial public release ([3bd4db5](https://github.com/getmilpa/live-web/commit/3bd4db5de4f60657710349a267d38b134ffd60f8))
* overriding somebody else's component is not the same act as shipping your own ([#58](https://github.com/getmilpa/live-web/issues/58)) ([b32b696](https://github.com/getmilpa/live-web/commit/b32b6965803e5aa56b987041296ba926ab87ad8e))
* render field errors server-side and add the schema form renderer ([bd30b29](https://github.com/getmilpa/live-web/commit/bd30b291afa19fb4e1c5fe6db3cf97afc5367afb))
* **runtime:** one runtime per page — MilpaLive.register, a double-load guard, LiveBoot as the one emitter, a composite endpoint ([#34](https://github.com/getmilpa/live-web/issues/34)) ([bf3b8c0](https://github.com/getmilpa/live-web/commit/bf3b8c05fd4aeae1c6a41c4a8f29b28b521f65fc))
* **runtime:** ship the remote runtime and the page boot — the live loop's client half, and the door's assets ([#13](https://github.com/getmilpa/live-web/issues/13)) ([ddfad01](https://github.com/getmilpa/live-web/commit/ddfad011af6d630cd7e8014273681883b80e9931))
* **runtime:** the local runtime owns milpaDataTable — it now backs every local factory its renderers emit ([#17](https://github.com/getmilpa/live-web/issues/17)) ([0521dfc](https://github.com/getmilpa/live-web/commit/0521dfc6c747df8c244a366c6093d54c4766f71b))
* **runtime:** the remote runtime backs milpaAutocomplete — server-search over the wire, focus kept ([#20](https://github.com/getmilpa/live-web/issues/20)) ([0c2bde2](https://github.com/getmilpa/live-web/commit/0c2bde2547e5eea39b41d5653b888bb0e5f9b8a9))
* **runtime:** the remote runtime's transport is pluggable — a native shell can bridge the POST ([#22](https://github.com/getmilpa/live-web/issues/22)) ([822c74d](https://github.com/getmilpa/live-web/commit/822c74da9a28bd5e39022ac09679849532b41cbd))
* **security:** an action may declare scopeBy to authorize per a payload field, not the action name ([#15](https://github.com/getmilpa/live-web/issues/15)) ([2398cd2](https://github.com/getmilpa/live-web/commit/2398cd2e3bf037739e4fc3f80692a294f520e878))
* shared signals — one truth projected reactively to many components ([#30](https://github.com/getmilpa/live-web/issues/30)) ([e4a711f](https://github.com/getmilpa/live-web/commit/e4a711f300935c56fe35b2531d904e29cf222ca7))
* ship the component stylesheet for independent screens ([#75](https://github.com/getmilpa/live-web/issues/75)) ([d0b1a34](https://github.com/getmilpa/live-web/commit/d0b1a34283522fc8bf8c393c3aa9283c56e8e943))
* ship the design tokens, so a surface can look like the house without copying them ([#42](https://github.com/getmilpa/live-web/issues/42)) ([b6b6f6e](https://github.com/getmilpa/live-web/commit/b6b6f6eb2bef28e607ae13022e84bd631f9e8aaa))
* ship the faces the tokens name, as woff2, so a surface can look like itself offline ([#44](https://github.com/getmilpa/live-web/issues/44)) ([7dad129](https://github.com/getmilpa/live-web/commit/7dad12907948b67ba4162f04495e6f62fd119286))
* StateMachineHtmlRenderer — a server-side HTML page for the state-machine contract ([#24](https://github.com/getmilpa/live-web/issues/24)) ([1334504](https://github.com/getmilpa/live-web/commit/1334504d51dacc72df21ba73384ae82d1402b769))
* sync @milpa/design 0.10.0 styles, tokens, and primitives renderer ([#103](https://github.com/getmilpa/live-web/issues/103)) ([b865fb7](https://github.com/getmilpa/live-web/commit/b865fb71250a3dc910db598ef1f3797ae11c3378))
* the authorizer reads either action shape, so declaring intent costs no authorization ([#38](https://github.com/getmilpa/live-web/issues/38)) ([726d34f](https://github.com/getmilpa/live-web/commit/726d34feab08668c284953160740aba1556a3d9b))
* the dispatcher enters this package already knowing every event it will see ([#40](https://github.com/getmilpa/live-web/issues/40)) ([c0d17f3](https://github.com/getmilpa/live-web/commit/c0d17f3c708cfbdaf7119f07c25c771b6044db74))
* the house's mark is a component that carries its own look ([#50](https://github.com/getmilpa/live-web/issues/50)) ([df28f23](https://github.com/getmilpa/live-web/commit/df28f23e64d6a66780cf677615cde0bd2c93248f))
* the wordmark ships as the kit's vector ([#48](https://github.com/getmilpa/live-web/issues/48)) ([d584ab8](https://github.com/getmilpa/live-web/commit/d584ab8586d23b8a01131aab3f582c17b47e893e))


### Bug Fixes

* admit every minor of milpa/live, not just 0.18 ([#36](https://github.com/getmilpa/live-web/issues/36)) ([c257970](https://github.com/getmilpa/live-web/commit/c257970517c08b82ba6ae5b607e00bfcfce0cf73))
* catch up with the family's published versions ([a88b6a8](https://github.com/getmilpa/live-web/commit/a88b6a8756d22525c81421f2bae69f4c33a89818))
* **code-block:** hover brightens without drawing a box, and the command is finally in the mono face ([#71](https://github.com/getmilpa/live-web/issues/71)) ([11b5183](https://github.com/getmilpa/live-web/commit/11b51835890764d9749b7d4451c2cddaabdb6072))
* **code-block:** it typesets, it keeps an edge, and it announces — none of which it did ([#67](https://github.com/getmilpa/live-web/issues/67)) ([077bee0](https://github.com/getmilpa/live-web/commit/077bee0f045657a7683373d1215a186f019d9915))
* **code-block:** the block's own rule was scoped into a descendant of itself ([#64](https://github.com/getmilpa/live-web/issues/64)) ([8b22bfc](https://github.com/getmilpa/live-web/commit/8b22bfc7ea79d2ddedbe7ac5747788f52f30c65b))
* **code-block:** two empty rows per block, and a host page repainting the command ([#65](https://github.com/getmilpa/live-web/issues/65)) ([d6c277f](https://github.com/getmilpa/live-web/commit/d6c277f5720afcea90affc0291342292419484dc))
* **deps:** el pin de milpa/core acepta la linea 0.7 ([f26f205](https://github.com/getmilpa/live-web/commit/f26f205751b06a646d1c5ede61ce7b77e820cc9d))
* hold dispatch effects until the swapped DOM is re-bound ([#49](https://github.com/getmilpa/live-web/issues/49)) ([eeeb33d](https://github.com/getmilpa/live-web/commit/eeeb33dc7adb06b46e87f78c25259a28e448e759))
* hold dispatch effects until the swapped DOM is re-bound (greenhouse decisions/0389) ([7bbb8d1](https://github.com/getmilpa/live-web/commit/7bbb8d181cd7c33a66fbfc96d695ccc134df5935))
* **live-web:** delegate RootResolver and canonical JSON signing to milpa/core and deprecate MilpaDesign ([#99](https://github.com/getmilpa/live-web/issues/99)) ([dc6627a](https://github.com/getmilpa/live-web/commit/dc6627a18e94b13b3dfce86a9313042da6de1f9f))
* **live-web:** preserve tab focus and sync named disclosures ([#105](https://github.com/getmilpa/live-web/issues/105)) ([dfb8a1d](https://github.com/getmilpa/live-web/commit/dfb8a1d21d30a0c40987e01f10c7bc69a8b86b13))
* **live-web:** reject damaged nonce journals and serialize atomic replacements ([#112](https://github.com/getmilpa/live-web/issues/112)) ([163e7b5](https://github.com/getmilpa/live-web/commit/163e7b53b1dea9d2e3055120a78c440a40729d5b))
* **live-web:** render finite decimal ARIA values for progress bars ([#107](https://github.com/getmilpa/live-web/issues/107)) ([915dd32](https://github.com/getmilpa/live-web/commit/915dd32e411a9ba16be55db8152d9f98a82b1464))
* **live-web:** reset only the fields confirmed by a live submission ([#109](https://github.com/getmilpa/live-web/issues/109)) ([88a3423](https://github.com/getmilpa/live-web/commit/88a34239d7550f75d559d32ac7bb2e0e57fb094c))
* receive milpa/core 0.6 — pin bump ([272d7f6](https://github.com/getmilpa/live-web/commit/272d7f6f2d5a17ae6cd107cd822c7ecba15c6ad3))
* reconcile dynamic component assets ([2f031d0](https://github.com/getmilpa/live-web/commit/2f031d06fe32f68b0ed03aac7ed977d2fd7e9794))
* **rendering:** a renderer reads only what its component declares ([#87](https://github.com/getmilpa/live-web/issues/87)) ([c85d48a](https://github.com/getmilpa/live-web/commit/c85d48aad6d25c0e699bfbf5b621ed04ad5e5bce))
* resolve inherited actions to their signed root ([0771bc0](https://github.com/getmilpa/live-web/commit/0771bc0029e5669dad077195a8f66253da0b69ba))
* resolve the design path vendor-aware ([500b382](https://github.com/getmilpa/live-web/commit/500b38277d9ee95e384d7a448142e129467565e9))
* retire the message API nothing asked for ([#56](https://github.com/getmilpa/live-web/issues/56)) ([2e4613a](https://github.com/getmilpa/live-web/commit/2e4613ad4aa43d098a0c0e65f74e684de28123d5))
* retire what nothing calls ([#52](https://github.com/getmilpa/live-web/issues/52)) ([a4ff9f5](https://github.com/getmilpa/live-web/commit/a4ff9f5e480ba281fb660f849c15ff1b22f679a5))
* **runtime:** the remote runtime finds the signed envelope wherever the renderer put it, and swaps cleanly ([#18](https://github.com/getmilpa/live-web/issues/18)) ([b42a523](https://github.com/getmilpa/live-web/commit/b42a52358d0e901a37bba38b32b78633b7127b9c))
* ship templates/ (the HTML renderers default to them) ([f800b05](https://github.com/getmilpa/live-web/commit/f800b0561c278067b5f898da745c022333613438))


### Miscellaneous Chores

* release 0.1.0 ([e92d274](https://github.com/getmilpa/live-web/commit/e92d274dea87da496d62431f6cea7066e8d51131))
* release 0.1.1 ([3501628](https://github.com/getmilpa/live-web/commit/3501628d3aa9efd27fa56d02a93bb44fa166316d))

## [0.34.4](https://github.com/getmilpa/live-web/compare/v0.34.3...v0.34.4) (2026-12-20)


### Bug Fixes

* **live-web:** reject damaged nonce journals and serialize atomic replacements ([#112](https://github.com/getmilpa/live-web/issues/112)) ([163e7b5](https://github.com/getmilpa/live-web/commit/163e7b53b1dea9d2e3055120a78c440a40729d5b))

## [0.34.3](https://github.com/getmilpa/live-web/compare/v0.34.2...v0.34.3) (2026-12-20)


### Bug Fixes

* **live-web:** reset only the fields confirmed by a live submission ([#109](https://github.com/getmilpa/live-web/issues/109)) ([88a3423](https://github.com/getmilpa/live-web/commit/88a34239d7550f75d559d32ac7bb2e0e57fb094c))

## [0.34.2](https://github.com/getmilpa/live-web/compare/v0.34.1...v0.34.2) (2026-12-17)

### Bug Fixes

* Render finite decimal progress bounds and current values, including `100000000000000` and small fractions. Indeterminate progress bars still omit `aria-valuenow`.
* Keep restored values within the advertised range and handle numeric overflow without emitting invalid ARIA attributes.
* Check the local component name and owner document before compiling or serializing XHTML.

## [0.34.1](https://github.com/getmilpa/live-web/compare/v0.34.0...v0.34.1) (2026-12-16)


### Bug Fixes

* **live-web:** preserve tab focus and sync named disclosures ([#105](https://github.com/getmilpa/live-web/issues/105)) ([dfb8a1d](https://github.com/getmilpa/live-web/commit/dfb8a1d21d30a0c40987e01f10c7bc69a8b86b13))

## [0.34.0](https://github.com/getmilpa/live-web/compare/v0.33.0...v0.34.0) (2026-12-16)


### Features

* sync @milpa/design 0.10.0 styles, tokens, and primitives renderer ([#103](https://github.com/getmilpa/live-web/issues/103)) ([b865fb7](https://github.com/getmilpa/live-web/commit/b865fb71250a3dc910db598ef1f3797ae11c3378))

## [0.33.0](https://github.com/getmilpa/live-web/compare/v0.32.1...v0.33.0) (2026-12-16)


### Features

* add PrimitivesHtmlRenderer for Dynamic UI v2 primitives and non-destructive keyed DOM morphing ([#101](https://github.com/getmilpa/live-web/issues/101)) ([6434b86](https://github.com/getmilpa/live-web/commit/6434b86be022f742b9adf200b06d7b2c258cdfa9))

## [0.32.1](https://github.com/getmilpa/live-web/compare/v0.32.0...v0.32.1) (2026-12-16)


### Bug Fixes

* **live-web:** delegate RootResolver and canonical JSON signing to milpa/core and deprecate MilpaDesign ([#99](https://github.com/getmilpa/live-web/issues/99)) ([dc6627a](https://github.com/getmilpa/live-web/commit/dc6627a18e94b13b3dfce86a9313042da6de1f9f))

## [0.32.0](https://github.com/getmilpa/live-web/compare/v0.31.1...v0.32.0) (2026-12-16)


### Features

* **live-web:** wire component scoping attrs, StateMachine remote actions, ActionContract invokes, and remote JS fixes ([#97](https://github.com/getmilpa/live-web/issues/97)) ([ae228c2](https://github.com/getmilpa/live-web/commit/ae228c2deb781af950c5d2282c0a6be6a51a6a85))

## [0.31.1](https://github.com/getmilpa/live-web/compare/v0.31.0...v0.31.1) (2026-09-26)


### Bug Fixes

* **rendering:** a renderer reads only what its component declares ([#87](https://github.com/getmilpa/live-web/issues/87)) ([c85d48a](https://github.com/getmilpa/live-web/commit/c85d48aad6d25c0e699bfbf5b621ed04ad5e5bce))

## [0.31.0](https://github.com/getmilpa/live-web/compare/v0.30.2...v0.31.0) (2026-09-24)


### Features

* **components:** content, readable entries painted through their roles ([#85](https://github.com/getmilpa/live-web/issues/85)) ([6cc32aa](https://github.com/getmilpa/live-web/commit/6cc32aa1ff457cf756bff0db444fc1b80a7067ef))

## [0.30.2](https://github.com/getmilpa/live-web/compare/v0.30.1...v0.30.2) (2026-09-22)


### Bug Fixes

* reconcile dynamic component assets ([2f031d0](https://github.com/getmilpa/live-web/commit/2f031d06fe32f68b0ed03aac7ed977d2fd7e9794))
* resolve inherited actions to their signed root ([0771bc0](https://github.com/getmilpa/live-web/commit/0771bc0029e5669dad077195a8f66253da0b69ba))

## [0.30.1](https://github.com/getmilpa/live-web/compare/v0.30.0...v0.30.1) (2026-09-20)


### Bug Fixes

* hold dispatch effects until the swapped DOM is re-bound ([#49](https://github.com/getmilpa/live-web/issues/49)) ([eeeb33d](https://github.com/getmilpa/live-web/commit/eeeb33dc7adb06b46e87f78c25259a28e448e759))
* hold dispatch effects until the swapped DOM is re-bound (greenhouse decisions/0389) ([7bbb8d1](https://github.com/getmilpa/live-web/commit/7bbb8d181cd7c33a66fbfc96d695ccc134df5935))

## [0.30.0](https://github.com/getmilpa/live-web/compare/v0.29.0...v0.30.0) (2026-09-12)


### Features

* let server-owned forms opt out of browser storage ([ab8ad12](https://github.com/getmilpa/live-web/commit/ab8ad12b8733c40d48ef2921878b278a75442dbd))
* let server-owned forms opt out of browser storage ([cb60293](https://github.com/getmilpa/live-web/commit/cb60293c424cf797f8d0e4cc718cd8c7f9d8cda7))

## [0.29.0](https://github.com/getmilpa/live-web/compare/v0.28.0...v0.29.0) (2026-09-12)


### Features

* expose generic signed component actions ([#77](https://github.com/getmilpa/live-web/issues/77)) ([7df4b45](https://github.com/getmilpa/live-web/commit/7df4b45b37537c7d4a80087e1749c39918cfbe18))

## [0.28.0](https://github.com/getmilpa/live-web/compare/v0.27.0...v0.28.0) (2026-09-12)


### Features

* ship the component stylesheet for independent screens ([#75](https://github.com/getmilpa/live-web/issues/75)) ([d0b1a34](https://github.com/getmilpa/live-web/commit/d0b1a34283522fc8bf8c393c3aa9283c56e8e943))

## [0.27.0](https://github.com/getmilpa/live-web/compare/v0.26.1...v0.27.0) (2026-09-11)


### Features

* **design:** the canon is called, not typed — one prefix in, the whole URL set out ([#73](https://github.com/getmilpa/live-web/issues/73)) ([9b88ff8](https://github.com/getmilpa/live-web/commit/9b88ff8b5fdbf66774fe4d047ed4e93ed19c3150))

## [0.26.1](https://github.com/getmilpa/live-web/compare/v0.26.0...v0.26.1) (2026-09-11)


### Bug Fixes

* **code-block:** hover brightens without drawing a box, and the command is finally in the mono face ([#71](https://github.com/getmilpa/live-web/issues/71)) ([11b5183](https://github.com/getmilpa/live-web/commit/11b51835890764d9749b7d4451c2cddaabdb6072))

## [0.26.0](https://github.com/getmilpa/live-web/compare/v0.25.2...v0.26.0) (2026-09-11)


### Features

* **code-block:** a compact variant, so a listed command still offers to be taken ([#69](https://github.com/getmilpa/live-web/issues/69)) ([0bb3b25](https://github.com/getmilpa/live-web/commit/0bb3b2553b86eb16da482305e3ad57dda467ebce))

## [0.25.2](https://github.com/getmilpa/live-web/compare/v0.25.1...v0.25.2) (2026-09-11)


### Bug Fixes

* **code-block:** it typesets, it keeps an edge, and it announces — none of which it did ([#67](https://github.com/getmilpa/live-web/issues/67)) ([077bee0](https://github.com/getmilpa/live-web/commit/077bee0f045657a7683373d1215a186f019d9915))

## [0.25.1](https://github.com/getmilpa/live-web/compare/v0.25.0...v0.25.1) (2026-09-11)


### Bug Fixes

* **code-block:** two empty rows per block, and a host page repainting the command ([#65](https://github.com/getmilpa/live-web/issues/65)) ([d6c277f](https://github.com/getmilpa/live-web/commit/d6c277f5720afcea90affc0291342292419484dc))

## [0.25.0](https://github.com/getmilpa/live-web/compare/v0.24.0...v0.25.0) (2026-09-11)


### Features

* **components:** a code block is a component, and this package declares its own ([#62](https://github.com/getmilpa/live-web/issues/62)) ([2372e00](https://github.com/getmilpa/live-web/commit/2372e0066853213b8a84f68670e27e98dddda183))


### Bug Fixes

* **code-block:** the block's own rule was scoped into a descendant of itself ([#64](https://github.com/getmilpa/live-web/issues/64)) ([8b22bfc](https://github.com/getmilpa/live-web/commit/8b22bfc7ea79d2ddedbe7ac5747788f52f30c65b))

## [0.24.0](https://github.com/getmilpa/live-web/compare/v0.23.0...v0.24.0) (2026-09-10)


### Features

* **design:** the app icon ships with the design assets, and its `<link>` has one author ([#60](https://github.com/getmilpa/live-web/issues/60)) ([42bce6f](https://github.com/getmilpa/live-web/commit/42bce6f30091f882bb3814da15edb9589485f8e5))

## [0.23.0](https://github.com/getmilpa/live-web/compare/v0.22.1...v0.23.0) (2026-09-09)


### Features

* overriding somebody else's component is not the same act as shipping your own ([#58](https://github.com/getmilpa/live-web/issues/58)) ([b32b696](https://github.com/getmilpa/live-web/commit/b32b6965803e5aa56b987041296ba926ab87ad8e))

## [0.22.1](https://github.com/getmilpa/live-web/compare/v0.22.0...v0.22.1) (2026-09-09)


### Bug Fixes

* retire the message API nothing asked for ([#56](https://github.com/getmilpa/live-web/issues/56)) ([2e4613a](https://github.com/getmilpa/live-web/commit/2e4613ad4aa43d098a0c0e65f74e684de28123d5))

## [0.22.0](https://github.com/getmilpa/live-web/compare/v0.21.1...v0.22.0) (2026-09-09)


### Features

* a component's words travel with the component ([#54](https://github.com/getmilpa/live-web/issues/54)) ([81e6085](https://github.com/getmilpa/live-web/commit/81e6085a1511f5f9462019569fb10dc254eac6cb))

## [0.21.1](https://github.com/getmilpa/live-web/compare/v0.21.0...v0.21.1) (2026-09-09)


### Bug Fixes

* retire what nothing calls ([#52](https://github.com/getmilpa/live-web/issues/52)) ([a4ff9f5](https://github.com/getmilpa/live-web/commit/a4ff9f5e480ba281fb660f849c15ff1b22f679a5))

## [0.21.0](https://github.com/getmilpa/live-web/compare/v0.20.0...v0.21.0) (2026-09-09)


### Features

* the house's mark is a component that carries its own look ([#50](https://github.com/getmilpa/live-web/issues/50)) ([df28f23](https://github.com/getmilpa/live-web/commit/df28f23e64d6a66780cf677615cde0bd2c93248f))

## [0.20.0](https://github.com/getmilpa/live-web/compare/v0.19.0...v0.20.0) (2026-09-09)


### Features

* the wordmark ships as the kit's vector ([#48](https://github.com/getmilpa/live-web/issues/48)) ([d584ab8](https://github.com/getmilpa/live-web/commit/d584ab8586d23b8a01131aab3f582c17b47e893e))

## [0.19.0](https://github.com/getmilpa/live-web/compare/v0.18.0...v0.19.0) (2026-09-09)


### Features

* a component's styles and script travel with the component ([#46](https://github.com/getmilpa/live-web/issues/46)) ([6223e21](https://github.com/getmilpa/live-web/commit/6223e21a8832e1b27c10a6c22837507a14e31bd8))

## [0.18.0](https://github.com/getmilpa/live-web/compare/v0.17.0...v0.18.0) (2026-09-09)


### Features

* ship the faces the tokens name, as woff2, so a surface can look like itself offline ([#44](https://github.com/getmilpa/live-web/issues/44)) ([7dad129](https://github.com/getmilpa/live-web/commit/7dad12907948b67ba4162f04495e6f62fd119286))

## [0.17.0](https://github.com/getmilpa/live-web/compare/v0.16.0...v0.17.0) (2026-09-09)


### Features

* ship the design tokens, so a surface can look like the house without copying them ([#42](https://github.com/getmilpa/live-web/issues/42)) ([b6b6f6e](https://github.com/getmilpa/live-web/commit/b6b6f6eb2bef28e607ae13022e84bd631f9e8aaa))

## [0.16.0](https://github.com/getmilpa/live-web/compare/v0.15.0...v0.16.0) (2026-09-08)


### Features

* the dispatcher enters this package already knowing every event it will see ([#40](https://github.com/getmilpa/live-web/issues/40)) ([c0d17f3](https://github.com/getmilpa/live-web/commit/c0d17f3c708cfbdaf7119f07c25c771b6044db74))

## [0.15.0](https://github.com/getmilpa/live-web/compare/v0.14.1...v0.15.0) (2026-09-07)


### Features

* the authorizer reads either action shape, so declaring intent costs no authorization ([#38](https://github.com/getmilpa/live-web/issues/38)) ([726d34f](https://github.com/getmilpa/live-web/commit/726d34feab08668c284953160740aba1556a3d9b))

## [0.14.1](https://github.com/getmilpa/live-web/compare/v0.14.0...v0.14.1) (2026-09-06)


### Bug Fixes

* admit every minor of milpa/live, not just 0.18 ([#36](https://github.com/getmilpa/live-web/issues/36)) ([c257970](https://github.com/getmilpa/live-web/commit/c257970517c08b82ba6ae5b607e00bfcfce0cf73))

## [0.14.0](https://github.com/getmilpa/live-web/compare/v0.13.0...v0.14.0) (2026-09-05)


### Features

* **runtime:** one runtime per page — MilpaLive.register, a double-load guard, LiveBoot as the one emitter, a composite endpoint ([#34](https://github.com/getmilpa/live-web/issues/34)) ([bf3b8c0](https://github.com/getmilpa/live-web/commit/bf3b8c05fd4aeae1c6a41c4a8f29b28b521f65fc))

## [0.13.0](https://github.com/getmilpa/live-web/compare/v0.12.0...v0.13.0) (2026-09-03)


### Features

* derived (computed) and persistent signals ([#32](https://github.com/getmilpa/live-web/issues/32)) ([614637b](https://github.com/getmilpa/live-web/commit/614637bac5e7b764f76e3d30a2142c539791286a))

## [0.12.0](https://github.com/getmilpa/live-web/compare/v0.11.0...v0.12.0) (2026-09-03)


### Features

* shared signals — one truth projected reactively to many components ([#30](https://github.com/getmilpa/live-web/issues/30)) ([e4a711f](https://github.com/getmilpa/live-web/commit/e4a711f300935c56fe35b2531d904e29cf222ca7))

## [0.11.0](https://github.com/getmilpa/live-web/compare/v0.10.0...v0.11.0) (2026-09-03)


### Features

* a dispatch effect and a remote field factory ([#28](https://github.com/getmilpa/live-web/issues/28)) ([d90dd4f](https://github.com/getmilpa/live-web/commit/d90dd4f62b751146499c0677c7e223f928b2706c))

## [0.10.0](https://github.com/getmilpa/live-web/compare/v0.9.0...v0.10.0) (2026-09-03)


### Features

* cross-component render effects — a handler declares that another component re-paints ([#26](https://github.com/getmilpa/live-web/issues/26)) ([575ad68](https://github.com/getmilpa/live-web/commit/575ad68e0785afc5e2ab86fb533bd1e08ab4991d))

## [0.9.0](https://github.com/getmilpa/live-web/compare/v0.8.0...v0.9.0) (2026-08-29)


### Features

* StateMachineHtmlRenderer — a server-side HTML page for the state-machine contract ([#24](https://github.com/getmilpa/live-web/issues/24)) ([1334504](https://github.com/getmilpa/live-web/commit/1334504d51dacc72df21ba73384ae82d1402b769))

## [0.8.0](https://github.com/getmilpa/live-web/compare/v0.7.0...v0.8.0) (2026-08-28)


### Features

* **runtime:** the remote runtime's transport is pluggable — a native shell can bridge the POST ([#22](https://github.com/getmilpa/live-web/issues/22)) ([822c74d](https://github.com/getmilpa/live-web/commit/822c74da9a28bd5e39022ac09679849532b41cbd))

## [0.7.0](https://github.com/getmilpa/live-web/compare/v0.6.0...v0.7.0) (2026-08-28)


### Features

* **runtime:** the remote runtime backs milpaAutocomplete — server-search over the wire, focus kept ([#20](https://github.com/getmilpa/live-web/issues/20)) ([0c2bde2](https://github.com/getmilpa/live-web/commit/0c2bde2547e5eea39b41d5653b888bb0e5f9b8a9))

## [0.6.0](https://github.com/getmilpa/live-web/compare/v0.5.0...v0.6.0) (2026-08-28)


### Features

* **runtime:** the local runtime owns milpaDataTable — it now backs every local factory its renderers emit ([#17](https://github.com/getmilpa/live-web/issues/17)) ([0521dfc](https://github.com/getmilpa/live-web/commit/0521dfc6c747df8c244a366c6093d54c4766f71b))


### Bug Fixes

* **runtime:** the remote runtime finds the signed envelope wherever the renderer put it, and swaps cleanly ([#18](https://github.com/getmilpa/live-web/issues/18)) ([b42a523](https://github.com/getmilpa/live-web/commit/b42a52358d0e901a37bba38b32b78633b7127b9c))

## [0.5.0](https://github.com/getmilpa/live-web/compare/v0.4.0...v0.5.0) (2026-08-27)


### Features

* **security:** an action may declare scopeBy to authorize per a payload field, not the action name ([#15](https://github.com/getmilpa/live-web/issues/15)) ([2398cd2](https://github.com/getmilpa/live-web/commit/2398cd2e3bf037739e4fc3f80692a294f520e878))

## [0.4.0](https://github.com/getmilpa/live-web/compare/v0.3.2...v0.4.0) (2026-08-26)


### Features

* **runtime:** ship the remote runtime and the page boot — the live loop's client half, and the door's assets ([#13](https://github.com/getmilpa/live-web/issues/13)) ([ddfad01](https://github.com/getmilpa/live-web/commit/ddfad011af6d630cd7e8014273681883b80e9931))

## [0.2.2](https://github.com/getmilpa/live-web/compare/v0.2.1...v0.2.2) (2026-08-01)


### Bug Fixes

* **deps:** el pin de milpa/core acepta la linea 0.7 ([f26f205](https://github.com/getmilpa/live-web/commit/f26f205751b06a646d1c5ede61ce7b77e820cc9d))

## [0.2.1](https://github.com/getmilpa/live-web/compare/v0.2.0...v0.2.1) (2026-07-30)


### Bug Fixes

* catch up with the family's published versions ([a88b6a8](https://github.com/getmilpa/live-web/commit/a88b6a8756d22525c81421f2bae69f4c33a89818))

## [0.2.0](https://github.com/getmilpa/live-web/compare/v0.1.2...v0.2.0) (2026-07-28)


### Features

* render field errors server-side and add the schema form renderer ([bd30b29](https://github.com/getmilpa/live-web/commit/bd30b291afa19fb4e1c5fe6db3cf97afc5367afb))

## [0.1.2](https://github.com/getmilpa/live-web/compare/v0.1.1...v0.1.2) (2026-07-12)


### Bug Fixes

* receive milpa/core 0.6 — pin bump ([272d7f6](https://github.com/getmilpa/live-web/commit/272d7f6f2d5a17ae6cd107cd822c7ecba15c6ad3))

## [0.1.1](https://github.com/getmilpa/live-web/compare/v0.1.0...v0.1.1) (2026-07-09)


### Bug Fixes

* resolve the design path vendor-aware ([500b382](https://github.com/getmilpa/live-web/commit/500b38277d9ee95e384d7a448142e129467565e9))


### Miscellaneous Chores

* release 0.1.1 ([3501628](https://github.com/getmilpa/live-web/commit/3501628d3aa9efd27fa56d02a93bb44fa166316d))

## 0.1.0 (2026-07-08)


### Features

* milpa/live-web initial public release ([3bd4db5](https://github.com/getmilpa/live-web/commit/3bd4db5de4f60657710349a267d38b134ffd60f8))


### Bug Fixes

* ship templates/ (the HTML renderers default to them) ([f800b05](https://github.com/getmilpa/live-web/commit/f800b0561c278067b5f898da745c022333613438))


### Miscellaneous Chores

* release 0.1.0 ([e92d274](https://github.com/getmilpa/live-web/commit/e92d274dea87da496d62431f6cea7066e8d51131))
