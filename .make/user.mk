# user: the users of an instance (specific to suitecrm-core).

USER_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

.PHONY: user@hash

# Hash of a password, as SuiteCRM stores it: for the salesperson of the demos
# (GitHub secret SALES_PASSWORD_HASH). The password is typed hidden, never stored.
user@hash:
	@$(USER_SCRIPTS)/user/hash.sh
