# creativestyle/magesuite-coding-standards

## Overview

- Package: `creativestyle/magesuite-coding-standards` (type `phpcodesniffer-standard`, not a Magento module)
- Namespace: `MageSuite\` (no Composer autoload: PHPCS loads `MageSuite\Sniffs\*` and `MageSuite\Helper\*` from the installed standard; PHPMD loads its rule through the `file` attribute)
- GitLab repo: `magesuite/coding-standards`
- Project: reusable MageSuite package
- Depends on:
  - `squizlabs/php_codesniffer` ^3.9: the runner
  - `magento/magento-coding-standard` >=29: `Magento2` ruleset, also brings `PHPCompatibility` (`magento/php-compatibility-fork`)
  - `slevomat/coding-standard` ^8: type-hint sniffs
  - `dealerdirect/phpcodesniffer-composer-installer`: registers the standard in PHPCS `installed_paths`
  - PHPMD 3, phpcpd and `diffFilter` (`exussum12/coverage-checker`, only `require-dev` here) are needed by `bin/pipeline` but must come from the project
- Required by: `creativestyle/magesuite-core`; used by the `mgs-phpcs` skill of `creativestyle/magesuite-ai-tools` and referenced by its `rules/CODING_STANDARDS.md`

## Summary

The MageSuite PHP coding standard: a PHPCS ruleset (`MageSuite/ruleset.xml`) combining PSR-12, Magento2, Slevomat type hints and PHPCompatibility with a 200-character line limit, plus nine custom sniffs for MageSuite rules (no `use` imports, no message manager outside controllers, ScopeConfig only in configuration helpers, plugin namespaces and subject types, limits on if-conditions, nesting and method arguments). It also ships a PHPMD ruleset with a test-aware LongMethodName rule and a `bin/pipeline` script running phpcpd, phpcs and phpmd on the git diff of a package.

## Features

### 1. PHPCS ruleset `MageSuite`

- Entry: `MageSuite/ruleset.xml`; run with `vendor/bin/phpcs --standard=vendor/creativestyle/magesuite-coding-standards/MageSuite <files>`
- Logic:
  - `PSR12` + `Magento2` (docblock-required, void-tag, self-closing and `Translation.ConstantUsage` rules excluded) + `Generic.CodeAnalysis` (3 rules excluded) + `SlevomatCodingStandard.TypeHints` (traversable-specification, useless-annotation, const native type and array syntax rules excluded) + `PHPCompatibility` (except `NewReturnTypeDeclarations.trueFound`)
  - `Generic.Files.LineLength` 200, no absolute limit; this is the limit `rules/CODING_STANDARDS.md` of magesuite-ai-tools relies on
  - `declare(strict_types=1)` required (no spaces around `=`), except in `*.xml` and `*.phtml`
  - Slevomat `ParameterTypeHint`/`ReturnTypeHint` are off for paths containing `/Plugin/`
  - Files under `vendor/` are excluded unless under `vendor/creativestyle/`
- Gotchas:
  - `Squiz`, `PSR1`, `PSR2` are referenced and then fully excluded: they add nothing
  - Every sniff in `MageSuite/Sniffs/` is active automatically (PHPCS includes a standard's own `Sniffs/` directory); adding a file there enables it in every project without touching `ruleset.xml`
  - All custom sniffs report warnings, not errors; `phpcbf` fixes none of them

### 2. Custom sniffs (`MageSuite/Sniffs/`)

- Entry: one class per rule; sniff code `MageSuite.<Dir>.<Name>.<Code>`
- Logic:
  - `Classes/RequireFullPath`: `use` statement before the first `class` keyword → "use fully qualified class name"
  - `Classes/MessageManagerOnlyInController`: constructor parameter typed `\Magento\Framework\Message\ManagerInterface` outside a namespace containing `Controller`
  - `Classes/PrivateConstructParameters`: `private` tokens before a constructor (see Gotchas)
  - `Configuration/RequireConfigurationHelper`: constructor parameter typed `\Magento\Framework\App\Config\ScopeConfigInterface` unless namespace segment or class name is `Configuration` or `Config` (MGS-5072)
  - `Plugins/CorrectPath`: class in a file under `/Plugin/` whose namespace ends in `Plugin` (no mirrored target path)
  - `Plugins/MissingSubjectType`: `before*`/`after*`/`around*` method in `/Plugin/` without a type on its first parameter
  - `TooMany/IfConditions`: more than `conditionsLimit` 3 conditions (`&&`, `||`, `and`, `or`, `xor` + 1) in `if`/`elseif`
  - `TooMany/IfNestedLevel`: `if` at brace level − 1 above `nestedLevelLimit` 3 (class and method braces count, so inside a class method the fourth nested `if` is the first one reported; outside classes the count is one lower)
  - `TooMany/MethodArguments`: more than `argumentsLimit` 3 parameters, except constructors and `before/after/around*` methods in `/Plugin/`
  - `Template/UnderscorePrefix`: any variable starting with `$_` (all PHP files, not only templates; also superglobals)
  - Shared helper `MageSuite/Helper/Common.php::getNamespaceParts()` returns namespace segments last-first
- Gotchas:
  - `MessageManagerOnlyInController` and `RequireConfigurationHelper` test `array_search()` with `!`, so a matching type on the first constructor parameter (index 0) is not reported; they also only match the exact leading-backslash FQCN
  - `PrivateConstructParameters` scans from the previous `{` up to the `function` keyword, i.e. properties declared before the constructor and the constructor's own modifier, never its (promoted) parameters, despite its name
  - `RequireFullPath` reports nothing in files without a `class` keyword (interfaces, traits, enums, templates)

### 3. PHPMD ruleset and LongMethodName rule

- Entry: `phpmd.xml`; custom rule `MageSuite/MessDetector/Naming/LongMethodName.php` (resolved by PHPMD relative to the ruleset directory)
- Logic:
  - cleancode, codesize, controversial, design, naming, unusedcode with excludes; limits: TooManyFields 15, CyclomaticComplexity 15, NPath 200, CouplingBetweenObjects 15, LongVariable 50, LongClassName 60, method name 40
  - `LongMethodName` wraps `\PHPMD\Rule\Naming\LongMethodName` and skips methods of classes named `*Test` or extending a class from `testCaseClasses` (`PHPUnit\Framework\TestCase`, Magento `AbstractController`, `AbstractBackendController`)
- Gotchas:
  - Uses the PHPMD 3 API (`addProperty(string, bool|int|string)`, `Report` constructor); fails with PHPMD 2. PHPMD is not a dependency of this package

### 4. `bin/pipeline`

- Entry: `bin/pipeline <package path>` (Composer bin → `vendor/bin/pipeline`), runs scripts from `bin/jobs/`
- Logic:
  - Path containing `magesuite` → `phpcpd`, `phpcs-magesuite`, `phpmd-magesuite`: analyse the whole package, then `diffFilter` keeps only violations on changed lines
  - Otherwise → `phpcpd`, `phpcs`, `phpmd`: analyse whole files changed against `origin/HEAD`
  - phpmd jobs skip `*Test.php`; phpcpd excludes `<path>/Test`
- Gotchas:
  - Changed files come from `git diff origin/HEAD` in the package; needs an `origin/HEAD` ref
  - File lists are built as `<root>/<package path><file>` without a separator: pass the package path with a trailing slash, or `phpcs`/`phpmd` get non-existent paths (README example has none)
  - `sed -i -e` in `bin/jobs/phpcs` is GNU syntax; on macOS it leaves a backup file
  - `printf $jobs` prints only the first job name

## Dead code

- `codesniffer.yml`: GitLab CI template (phpcs on a whole repository); not included by any `.gitlab-ci.yml` found in the project or `vendor/creativestyle`

## Known inaccuracies

- README describes only `bin/pipeline`; the standard and the custom sniffs are not documented there
- Sniff behaviour differs from names/messages for `PrivateConstructParameters` (see above)

## Tests

None. Check a ruleset or sniff change by running phpcs on a sample file in a project: `vendor/bin/phpcs --standard=vendor/creativestyle/magesuite-coding-standards/MageSuite -s <file>` (`-s` shows sniff codes).
