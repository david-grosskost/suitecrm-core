# logo: the logo of the running instance (specific to suitecrm-core), as
# Administration → Paramètres système sets it (scripts/logo.php).

LOGO_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

# make logo@set FILE=/c/Users/David/Pictures/logo.png
FILE ?=
export FILE

.PHONY: logo@set

logo@set:
	@$(LOGO_SCRIPTS)/logo/set.sh
