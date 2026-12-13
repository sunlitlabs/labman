#!/bin/sh
# LabMan machine users. Sent by LabMan itself (not from the scripts repository) and run as root.
#
#   USERS_MODE   plan (say what would change), apply (change it) or scan (list the accounts here, change nothing)
#   SELF_USER    the account LabMan logs in as: never retired or changed here
#   SPEC         tab-separated lines, from LabMan:
#                  U <name> <sudo 0|1> <shell> <switch back on 0|1> <full name or ->   make sure this account exists
#                  K <name> <public key line>                          a key for that account
#                  R <name> <created 0|1>                              take this account back
#                  X <name>                                            take every key, sudo right and the login from an
#                                                                      account LabMan did not make (the admin asked)
#
# Accounts are never deleted. A retired account loses the keys and sudo rights LabMan gave it; one that
# LabMan created is also given a nologin shell and expired. Keys outside LabMan's marked block are untouched.

BEGIN='# BEGIN labman managed keys'
END='# END labman managed keys'
TAB=$(printf '\t')
failed=0
changes=0

say() { printf '%s\n' "$*"; }

# act "what this does" command args...   (runs the command only when applying)
act() {
    desc=$1
    shift
    changes=$((changes + 1))
    if [ "$USERS_MODE" = apply ]; then
        if "$@"; then say "+ $desc"; else say "! FAILED: $desc"; failed=1; fi
    else
        say "would: $desc"
    fi
}

home_of() { awk -F: -v u="$1" '$1 == u { print $6 }' /etc/passwd; }
uid_of() { awk -F: -v u="$1" '$1 == u { print $3 }' /etc/passwd; }
exists() { [ -n "$(uid_of "$1")" ]; }

# ---- building blocks (each is one act, so a plan lists them and an apply reports them)

make_user() { # name shell fullname
    if command -v useradd >/dev/null 2>&1; then
        if [ "$3" != "-" ]; then useradd -m -s "$2" -c "$3" "$1"; else useradd -m -s "$2" "$1"; fi
    elif command -v adduser >/dev/null 2>&1; then
        # BusyBox: -D leaves the password locked ("!"), which stops key logins on some sshd setups: use "*".
        if [ "$3" != "-" ]; then adduser -D -s "$2" -g "$3" "$1"; else adduser -D -s "$2" "$1"; fi
        sed -i "s/^$1:!:/$1:*:/" /etc/shadow 2>/dev/null || true
    else
        return 1
    fi
}

sudoers_file() { printf '/etc/sudoers.d/labman-%s' "$1"; }

grant_sudo() {
    f=$(sudoers_file "$1")
    tmp=$(mktemp)
    printf '%s ALL=(ALL) NOPASSWD:ALL\n' "$1" >"$tmp"
    if command -v visudo >/dev/null 2>&1 && ! visudo -cf "$tmp" >/dev/null 2>&1; then
        rm -f "$tmp"
        return 1
    fi
    mkdir -p /etc/sudoers.d
    install -m 0440 -o root -g root "$tmp" "$f" 2>/dev/null || { cp "$tmp" "$f" && chmod 0440 "$f"; }
    rm -f "$tmp"
}

revoke_sudo() { rm -f "$(sudoers_file "$1")"; }

# The current managed block of an authorized_keys file (without the markers), or nothing.
current_block() { # file
    [ -f "$1" ] || return 0
    awk -v b="$BEGIN" -v e="$END" '$0 == b { on = 1; next } $0 == e { on = 0; next } on { print }' "$1"
}

write_keys() { # name file keys-file(may be empty = remove the block)
    name=$1; file=$2; keys=$3
    dir=$(dirname "$file")
    mkdir -p "$dir"
    chmod 700 "$dir"
    tmp=$(mktemp "$dir/.labman.XXXXXX")
    if [ -f "$file" ]; then
        awk -v b="$BEGIN" -v e="$END" '$0 == b { skip = 1; next } $0 == e { skip = 0; next } !skip { print }' "$file" >"$tmp"
    fi
    if [ -s "$keys" ]; then
        { printf '%s\n' "$BEGIN"; cat "$keys"; printf '%s\n' "$END"; } >>"$tmp"
    fi
    chmod 600 "$tmp"
    chown "$name" "$tmp" 2>/dev/null || chown "$name:$(id -gn "$name" 2>/dev/null)" "$tmp"
    chown "$name" "$dir" 2>/dev/null || true
    mv "$tmp" "$file"
}

retire_account() { # name
    if command -v usermod >/dev/null 2>&1; then
        nologin=/usr/sbin/nologin
        [ -x "$nologin" ] || nologin=/sbin/nologin
        usermod -s "$nologin" -e 1 "$1"
    else
        sed -i "s#^\($1:[^:]*:[^:]*:[^:]*:[^:]*:[^:]*:\).*\$#\1/sbin/nologin#" /etc/passwd
    fi
}

reenable_account() { # name shell
    if command -v usermod >/dev/null 2>&1; then
        usermod -s "$2" -e "" "$1"
    else
        sed -i "s#^\($1:[^:]*:[^:]*:[^:]*:[^:]*:[^:]*:\).*\$#\1$2#" /etc/passwd
    fi
}

in_admin_group() {
    for g in sudo wheel admin; do
        if id -nG "$1" 2>/dev/null | tr ' ' '\n' | grep -qx "$g"; then return 0; fi
    done
    return 1
}

has_sudoers_entry() { grep -qsE "^$1[[:space:]]" /etc/sudoers /etc/sudoers.d/* 2>/dev/null; }

leave_admin_groups() { # name
    for g in sudo wheel admin; do
        if id -nG "$1" 2>/dev/null | tr ' ' '\n' | grep -qx "$g"; then
            gpasswd -d "$1" "$g" >/dev/null
        fi
    done
}

# Keep a copy of the file beside it, then empty it.
drop_all_keys() { # file
    cp -p "$1" "$1.labman-removed" && : >"$1"
}

# ---- scan: list the accounts people log in with (uid 1000 and up). Changes nothing.

if [ "$USERS_MODE" = scan ]; then
    awk -F: '$3 >= 1000 && $3 < 60000 { print $1 "\t" $3 "\t" $7 "\t" $6 }' /etc/passwd | while IFS="$TAB" read -r name uid shell home; do
        sudo=no
        if in_admin_group "$name"; then sudo=group; elif has_sudoers_entry "$name"; then sudo=rule; fi
        file="${home:-/home/$name}/.ssh/authorized_keys"
        keys=0
        mine=0
        if [ -f "$file" ]; then
            keys=$(grep -cvE '^[[:space:]]*(#|$)' "$file" || true)
            mine=$(current_block "$file" | grep -c . || true)
        fi
        locked=no
        case "$shell" in */nologin | */false) locked=yes ;; esac
        printf 'ACCOUNT\t%s\t%s\t%s\t%s\t%s\t%s\t%s\n' "$name" "$uid" "$shell" "$sudo" "$keys" "$mine" "$locked"
        # The public keys themselves, so an account can be taken into LabMan with the keys it already has.
        if [ -f "$file" ]; then
            grep -E '^(ssh-|ecdsa-|sk-)' "$file" | head -n 50 | while IFS= read -r line; do printf 'KEY\t%s\t%s\n' "$name" "$line"; done
        fi
    done
    echo "SCAN-DONE"
    exit 0
fi

# ---- the work

keys_for() { printf '%s\n' "$SPEC" | awk -F'\t' -v u="$1" '$1 == "K" && $2 == u { print $3 }'; }

LABMAN_NAMES=$(mktemp)
LABMAN_KEYS=$(mktemp)
trap 'rm -f "$LABMAN_NAMES" "$LABMAN_KEYS"' EXIT

# U lines
printf '%s\n' "$SPEC" | awk -F'\t' '$1 == "U"' >"$LABMAN_NAMES"
while IFS="$TAB" read -r kind name want_sudo shell reenable full; do
    [ "$kind" = U ] || continue

    if exists "$name"; then
        uid=$(uid_of "$name")
        if [ "$uid" -lt 1000 ] 2>/dev/null; then
            say "! refusing to manage $name: it is a system account (uid $uid)"
            failed=1
            continue
        fi
        if [ "$reenable" = 1 ]; then
            act "switch $name back on (shell $shell, no expiry)" reenable_account "$name" "$shell"
        fi
    else
        [ -x "$shell" ] || { say "note: $shell is not installed here, using /bin/sh for $name"; shell=/bin/sh; }
        act "create account $name (shell $shell)" make_user "$name" "$shell" "$full"
    fi

    # sudo
    f=$(sudoers_file "$name")
    if [ "$want_sudo" = 1 ]; then
        if [ ! -f "$f" ] || ! grep -q "^$name ALL=(ALL) NOPASSWD:ALL\$" "$f"; then
            act "give $name sudo rights" grant_sudo "$name"
        fi
    elif [ -f "$f" ]; then
        act "remove sudo rights from $name" revoke_sudo "$name"
    fi

    # keys
    keys_for "$name" >"$LABMAN_KEYS"
    home=$(home_of "$name")
    [ -n "$home" ] || home="/home/$name"
    file="$home/.ssh/authorized_keys"
    want=$(cat "$LABMAN_KEYS")
    have=$(current_block "$file")
    if [ "$want" != "$have" ]; then
        n=$(grep -c . "$LABMAN_KEYS" || true)
        act "set $name's SSH keys ($n key(s))" write_keys "$name" "$file" "$LABMAN_KEYS"
    fi
done <"$LABMAN_NAMES"

# R lines
printf '%s\n' "$SPEC" | awk -F'\t' '$1 == "R"' >"$LABMAN_NAMES"
: >"$LABMAN_KEYS"
while IFS="$TAB" read -r kind name created; do
    [ "$kind" = R ] || continue

    if [ "$name" = "$SELF_USER" ]; then
        say "! refusing to retire $name: LabMan connects as this account"
        failed=1
        continue
    fi
    if ! exists "$name"; then
        say "note: $name is already gone from this machine"
        continue
    fi
    uid=$(uid_of "$name")
    if [ "$uid" -lt 1000 ] 2>/dev/null; then
        say "! refusing to retire $name: it is a system account (uid $uid)"
        failed=1
        continue
    fi

    home=$(home_of "$name")
    file="${home:-/home/$name}/.ssh/authorized_keys"
    if [ -n "$(current_block "$file")" ]; then
        act "remove the SSH keys LabMan gave $name" write_keys "$name" "$file" "$LABMAN_KEYS"
    fi
    if [ -f "$(sudoers_file "$name")" ]; then
        act "remove sudo rights from $name" revoke_sudo "$name"
    fi
    if [ "$created" = 1 ]; then
        act "disable account $name (nologin shell, expired; the home directory is kept)" retire_account "$name"
    else
        say "note: $name existed before LabMan, so the account itself is left alone"
    fi
done <"$LABMAN_NAMES"

# X lines: accounts LabMan did not make, which an admin chose to take access away from
printf '%s\n' "$SPEC" | awk -F'\t' '$1 == "X"' >"$LABMAN_NAMES"
while IFS="$TAB" read -r kind name; do
    [ "$kind" = X ] || continue

    if [ "$name" = "$SELF_USER" ]; then
        say "! refusing to take access from $name: LabMan connects as this account"
        failed=1
        continue
    fi
    if ! exists "$name"; then
        say "note: $name is already gone from this machine"
        continue
    fi
    uid=$(uid_of "$name")
    if [ "$uid" -lt 1000 ] 2>/dev/null; then
        say "! refusing to take access from $name: it is a system account (uid $uid)"
        failed=1
        continue
    fi

    home=$(home_of "$name")
    file="${home:-/home/$name}/.ssh/authorized_keys"
    if [ -s "$file" ]; then
        act "remove every SSH key from $name (a copy stays beside it as authorized_keys.labman-removed)" drop_all_keys "$file"
    fi
    if in_admin_group "$name"; then
        act "take $name out of the sudo group" leave_admin_groups "$name"
    fi
    if [ -f "$(sudoers_file "$name")" ]; then
        act "remove sudo rights from $name" revoke_sudo "$name"
    fi
    if has_sudoers_entry "$name"; then
        say "note: $name is still named in a sudoers file LabMan did not write; check it by hand"
    fi
    act "disable account $name (nologin shell, expired; the home directory is kept)" retire_account "$name"
done <"$LABMAN_NAMES"

echo
if [ "$changes" -eq 0 ] && [ "$failed" -eq 0 ]; then
    say "RESULT: already up to date"
elif [ "$USERS_MODE" = apply ]; then
    say "RESULT: $changes change(s) applied"
else
    say "RESULT: $changes change(s) would be made"
fi

[ "$failed" -eq 0 ]
