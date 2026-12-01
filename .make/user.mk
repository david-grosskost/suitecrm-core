# user: the administrators of the running instance (specific to suitecrm-core).
# The same thing the demo workflow does on a server (scripts/user.php).

USER_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

# make user@create USER_NAME=simon USER_FIRST_NAME=Simon USER_LAST_NAME=Cyclo USER_EMAIL=…
# The password is asked for, typed hidden.
USER_NAME ?=
USER_FIRST_NAME ?=
USER_LAST_NAME ?=
USER_EMAIL ?=
export USER_NAME USER_FIRST_NAME USER_LAST_NAME USER_EMAIL

.PHONY: user@create user@password-hash

# Creates or updates an administrator: its password typed hidden, or a
# single-use password, generated and shown.
user@create:
	@$(USER_SCRIPTS)/user/create.sh

# Hash of a password, as SuiteCRM stores it: for the salesperson of the demos
# (GitHub secret SALES_PASSWORD_HASH). The password is
# typed hidden, never stored.
user@password-hash:
	@$(USER_SCRIPTS)/user/password-hash.sh
