.PHONY: default
default: lint

.PHONY: fix
fix: cs-fix

.PHONY: lint
lint: lint-composer deptrac

.PHONY: lint-composer
lint-composer:
	composer validate --strict
	composer normalize --dry-run

.PHONY: test
test: vendor-bin/tools/vendor
	php -d phar.readonly=0 vendor/bin/phpunit --colors=always

.PHONY: coverage
coverage: vendor-bin/tools/vendor
	php -d phar.readonly=0 vendor/bin/phpunit --colors=always --coverage-clover=build/logs/clover.xml

.PHONY: infection
infection: vendor-bin/tools/vendor
	XDEBUG_MODE=coverage vendor/bin/infection --threads=4 --show-mutations=0

.PHONY: cs
cs: vendor-bin/tools/vendor
	vendor/bin/php-cs-fixer fix  --verbose --diff --dry-run

.PHONY: cs-fix
cs-fix: vendor-bin/tools/vendor
	vendor/bin/php-cs-fixer fix --verbose

.PHONY: phpstan
phpstan: vendor-bin/tools/vendor
	vendor/bin/phpstan analyse

.PHONY: deptrac
deptrac: vendor-bin/tools/vendor
	vendor/bin/deptrac analyse --config-file=deptrac.yaml --no-progress

.PHONY: phpmd
phpmd: vendor-bin/tools/vendor
	vendor/bin/phpmd src ansi phpmd.xml
	vendor/bin/phpmd tests ansi phpmd-tests.xml

.PHONY: check-dependencies
check-dependencies: vendor-bin/tools/vendor
	vendor/bin/composer-require-checker check --config-file composer-require.json composer.json

#
# Installation tasks
#

vendor-bin/tools/vendor:
	composer --working-dir=vendor-bin/tools install

