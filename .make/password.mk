# password: the passwords of the users of an instance (specific to suitecrm-core).

PASSWORD_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

.PHONY: password@hash

# Hash of a password, as SuiteCRM stores it: for the salesperson of the demos
# (GitHub secret SALES_PASSWORD_HASH), or make user@create. The password is typed hidden, never stored.
password@hash:
	@$(PASSWORD_SCRIPTS)/password/hash.sh
