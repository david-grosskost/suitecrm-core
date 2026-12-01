# user: the administrators of the running instance (specific to suitecrm-core).
# The same thing the demo workflow does on a server (scripts/user.php).

USER_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

# make user@create USER_NAME=simon USER_FIRST_NAME=Simon USER_LAST_NAME=Cyclo [USER_EMAIL=…]
# The password hash is asked for, not given here: make would read its $ signs.
USER_NAME ?=
USER_FIRST_NAME ?=
USER_LAST_NAME ?=
USER_EMAIL ?=
export USER_NAME USER_FIRST_NAME USER_LAST_NAME USER_EMAIL

.PHONY: user@create

# Creates or updates an administrator: with the hash of its password (make
# password@hash), its own; without, a single-use password, generated and shown.
user@create:
	@$(USER_SCRIPTS)/user/create.sh
