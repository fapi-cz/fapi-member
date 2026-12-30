help: ## list available targets (this page)
	@awk 'BEGIN {FS = ":.*?## "} /^[0-9a-zA-Z_-]+:.*?## / {printf "\033[36m%-45s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)

install-cs: ## install cs
	docker exec wordpress /bin/sh -c 'php ./wp-content/plugins/fapi-member/wpcs/vendor/bin/phpcs --config-set installed_paths ./wp-content/plugins/fapi-member/wpcs/'

cs: ## cs
	docker exec wordpress /bin/sh -c 'php ./wp-content/plugins/fapi-member/wpcs/vendor/bin/phpcs ./wp-content/plugins/fapi-member/src --standard=./wp-content/plugins/fapi-member/wpcs/WordPress/ruleset.xml --encoding=utf-8 --tab-width=4 --colors -sp'

cbf: ## cbf
	docker exec wordpress /bin/sh -c 'php ./wp-content/plugins/fapi-member/wpcs/vendor/bin/phpcbf ./wp-content/plugins/fapi-member/src --standard=./wp-content/plugins/fapi-member/wpcs/WordPress/ruleset.xml --encoding=utf-8 --tab-width=4 --colors -sp'

composer-wpcs-install: ## Run composer update
	docker run --rm --interactive --tty --volume "$$PWD/wpcs:/app" --user "$$(id -u):$$(id -g)" --volume ~/.ssh:/root/.ssh  composer:2 install --ignore-platform-reqs

composer-wpcs-update: ## Run composer update
	docker run --rm --interactive --tty --volume "$$PWD/wpcs:/app" --user "$$(id -u):$$(id -g)" --volume ~/.ssh:/root/.ssh  composer:2 update --ignore-platform-reqs

composer-install: ## Run composer update
	docker run --rm --interactive --tty --volume "$$PWD:/app" --user "$$(id -u):$$(id -g)" --volume ~/.ssh:/root/.ssh  composer:2 install --ignore-platform-reqs

composer-dump: ## Run composer dump auto load
	docker run --rm --interactive --tty --volume "$$PWD:/app" --user "$$(id -u):$$(id -g)" --volume ~/.ssh:/root/.ssh  composer:2 dump-autoload --ignore-platform-reqs

composer-update: ## Run composer update
	docker run --rm --interactive --tty --volume "$$PWD:/app" --user "$$(id -u):$$(id -g)" --volume ~/.ssh:/root/.ssh  composer:2 update --ignore-platform-reqs

composer-require: ## Run composer outdated only linked dependencies
	docker run --rm --interactive --tty --volume "$$PWD:/app" --user "$$(id -u):$$(id -g)" --volume ~/.ssh:/root/.ssh  composer:2 require $(filter-out $@,$(MAKECMDGOALS)) --ignore-platform-reqs

composer-outdated: ## Run composer outdated only linked dependencies
	docker run --rm --interactive --tty --volume "$$PWD:/app" --user "$$(id -u):$$(id -g)" --volume ~/.ssh:/root/.ssh  composer:2 outdated -oD

js-build: ## Build editor
	docker exec node /bin/sh -c 'yarn webpack'

js-upgrade: ## Upgrade editor dependencies
	docker exec node /bin/sh -c 'yarn upgrade'

js-add: ## Add editor dependencies
	docker exec node /bin/sh -c 'yarn add $(filter-out $@,$(MAKECMDGOALS))'

js-outdated: ## List editor outdated dependencies
	docker exec node /bin/sh -c 'yarn outdated'

PLUGIN_FILE=fapi-member.php
README_FILE=readme.txt

update-version:
	@if [ -z "$(version)" ]; then \
		echo "Error: version parameter is required. Use 'make update-version version=NEW_VERSION'"; \
		exit 1; \
	fi
	sed -i "" -E "s/(Version:[[:space:]]+)[0-9]+(\.[0-9]+)?(\.[0-9]+)?/\1$(version)/" $(PLUGIN_FILE)
	sed -i "" -E "s/define\('FAPI_MEMBER_PLUGIN_VERSION', '.*'\);/define('FAPI_MEMBER_PLUGIN_VERSION', '$(version)');/" $(PLUGIN_FILE)
	sed -i "" -E "s/(Stable tag:[[:space:]]+)[0-9]+(\.[0-9]+)?(\.[0-9]+)?/\1$(version)/" $(README_FILE)
	echo "Version updated to $(version)"

build: ## Builds the plugin source code
	docker exec node yarn --cwd multiple-blocks install --frozen-lockfile
	docker exec node yarn --cwd multiple-blocks build
	yarn --cwd app install --frozen-lockfile
	$(MAKE) react-build
	$(MAKE) divi-build
	$(MAKE) package

MEMBER_TYPES = Arrays BoolType DateTimeFormat DateTimeFormatter Dates DatesImmutable Enum \
	ExtractableTypeInterface FloatArray FloatType Helpers/ExtractableHelpers IntArray IntType \
	InvalidTypeException StringArray StringType

.PHONY: stage-plugin package plugin-check
stage-plugin:
	if [ -d wp-build ]; then rm -r wp-build; fi
	mkdir wp-build
	mkdir wp-build/app
	mkdir wp-build/multiple-blocks
	cp fapi-member.php wp-build/fapi-member.php
	cp composer.json wp-build/composer.json
	cp uninstall.php wp-build/uninstall.php
	rsync -a --exclude='Divi' src/ wp-build/src/
	mkdir -p wp-build/src/Divi/includes
	mkdir -p wp-build/src/Divi/scripts
	rsync -a src/Divi/includes/ wp-build/src/Divi/includes/
	rsync -a src/Divi/scripts/ wp-build/src/Divi/scripts/
	cp src/Divi/FapiMemberDivi.php wp-build/src/Divi/FapiMemberDivi.php
	cp -r app/dist wp-build/app/dist
	rsync -a --exclude='*.test.js' --exclude='*.css' app/src/ wp-build/app/src/
	cp app/package.json app/yarn.lock app/webpack.config.js app/webpack.divi.config.js wp-build/app/
	cp -r vendor wp-build/vendor
	rsync -aR $(addprefix libs/smartemailing/types/src/,$(addsuffix .php,$(MEMBER_TYPES))) wp-build/
	rsync -a --exclude='/dist/' --exclude='/font/specimen_files/' media/ wp-build/media/
	cp -r languages wp-build/languages
	cp -r _sources wp-build/_sources
	cp -r multiple-blocks/build wp-build/multiple-blocks/build
	rsync -a --exclude='*.test.js' multiple-blocks/includes/ wp-build/multiple-blocks/includes/
	cp multiple-blocks/multiple-blocks.php wp-build/multiple-blocks/multiple-blocks.php
	cp multiple-blocks/package.json multiple-blocks/yarn.lock wp-build/multiple-blocks/
	cp multiple-blocks/webpack.config.js wp-build/multiple-blocks/webpack.config.js
	find wp-build -name '.DS_Store' -delete
	find wp-build -type f -name '*.map' -delete
	find wp-build -type f -name '*.txt' ! -name '*LICENSE*.txt' -delete
	find wp-build -type f -name '*.html' -delete
	cp readme.txt wp-build/readme.txt

plugin-check: stage-plugin ## Check the distribution on the local WordPress using Plugin Check
	docker compose -f .docker-fapi-member/docker-compose.yml run --rm -T \
		-v "$(CURDIR)/wp-build:/var/www/html/wp-content/plugins/fapi-member:ro" \
		--entrypoint sh wpcli -s < .docker-fapi-member/plugin-check.sh

package: stage-plugin ## Packages the prepared assets together with their sources
	if [ -d wp-build-test ]; then rm -r wp-build-test; fi
	mkdir -p wp-build-test/fapi-member
	cp -r wp-build/* wp-build-test/fapi-member/
	(cd wp-build-test && zip -r fapi-member.zip fapi-member)
	rm -rf wp-build-test/fapi-member
	php tests/package_tests.php wp-build-test/fapi-member.zip

prepare-deploy: isset-version ## Prepares everything for a deploy
	make update-version version=$(version)
	make composer-install
	make -B build
	rm -rf wp-svn
	svn co https://plugins.svn.wordpress.org/fapi-member wp-svn
	mkdir wp-svn/tags/$(version)
	cp -r wp-build/* wp-svn/tags/$(version)/
	rm -rf wp-svn/trunk/*
	cp -r wp-build/* wp-svn/trunk/

isset-version:
ifndef version
	$(error version not found. Please provide a version like 'make prepare-deploy version=x.y.z')
endif

git-commit: ## Amends a commit and rebases with master. If parameter m="Commit Name" is added, it will create a new commit instead.
	@git add -A
	@if [ -z "$(m)" ]; then \
		echo "\033[33mUpdating last commit..."; \
		$(MAKE) git-check-new-commits && git commit --amend --no-edit > /dev/null 2>&1; \
	else \
		echo "\033[33mCreating new commit with message $(m)..."; \
		git commit --allow-empty -m "$(m)" > /dev/null 2>&1; \
	fi
	@make git-rebase-master

git-push: ## Amends a commit and does a forced push. If parameter m="Commit Name" is added, it will create a new commit instead.
	@if [ -z "$(m)" ] ; then \
		$(MAKE) git-commit; \
		echo "\033[33mUpdating github branch..."; \
		$(MAKE) git-check-new-commits && echo "\033[37m" && git push --force-with-lease; \
	else \
		$(MAKE) git-commit m="$(m)"; \
		echo "\033[33mPushing branch to github...\033[37m"; \
		git push --force; \
	fi
	@echo "\033[32mBranch was successfully pushed\033[0m"

git-new-branch:
	@if [ -z "$(v)" ] || [ -z "$(m)" ]; then \
		echo "Error: Both 'issue' and 'commit' parameters are required."; \
		exit 1; \
	fi

	$(eval first_word := $(shell echo $(m) | awk '{ print tolower($$1) }' | sed 's/ed$$//'))
	$(eval rest_of_commit := $(shell echo $(m) | cut -d' ' -f2- | tr '[:upper:]' '[:lower:]' | sed 's/ /-/g'))
	$(eval final_branch_name := FAPI-MEMBER-$(v)-$(first_word)-$(rest_of_commit))

	@git checkout -b $(final_branch_name)
	make git-commit m="$(v) - $(m)"

git-rebase-master: ## Fetches data and rebases branch with master
	@echo "\033[33mRebasing with master...\033[34m"
	@git fetch --all --prune
	@git rebase origin/master
	@echo "\033[0m"

git-uncommit: git-check-new-commits ## Deletes last commit, but keeps changes
	@echo "\033[33mReturning last commit...\033[0m"
	@git reset --soft HEAD^

git-check-new-commits:
	@git fetch origin
	@if [ -z "$$(git log origin/master..HEAD --oneline)" ]; then \
		echo "\033[31mAction stopped \033[0m- No new commits in the current branch compared to master."; \
		exit 1; \
	else \
		echo "\033[32mAction allowed \033[0m- There are new commits in this branch compared to master."; \
	fi

src-build: ## Builds the src folder for deploy and creates a zip for testing on a live site.
	make -B build

react-build: ## Builds front end react
	yarn --cwd app build
	yarn --cwd app sass ../media/fapi-member-public.scss ../media/fapi-member-public.css --no-source-map

divi-build: ## Builds divi
	yarn --cwd app webpack --config webpack.divi.config.js --mode production

dc-up:
	make -C .docker-fapi-member dc-up

dc-down:
	make -C .docker-fapi-member dc-down

dc-restart:
	make -C .docker-fapi-member dc-down
	make -C .docker-fapi-member dc-up
