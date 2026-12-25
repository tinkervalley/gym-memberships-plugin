# Gym Memberships · Tinker Valley

[Download the WordPress ZIP](https://github.com/tinkervalley/gym-memberships-plugin/releases/latest/download/gym-memberships.zip)

A WordPress plugin for membership types, audiences, plans, and features. One Bricks query lists types, then the audiences inside a type, then the plans inside an audience. Link a plan to an existing post and query that post in Bricks.

## Install

Download **gym-memberships.zip** from [Releases](https://github.com/tinkervalley/gym-memberships-plugin/releases), not GitHub's source archive. In WordPress, upload that ZIP and activate Gym Memberships.

Sites that already stored content with the earlier `fwm_` post types keep that content. The first load renames those post types, the audience taxonomy, and the plugin's meta keys.

See `gym-memberships/readme.txt` for the membership screen, fields, and Bricks tags.

## Publish a version

1. Set the same `x.y.z` version in both places in `gym-memberships/gym-memberships.php`: the `Version` header and `GYM_VERSION`.
2. Commit that change on `main` and push it.
3. Tag that commit and push the tag:

```
git tag v1.3.0
git push origin v1.3.0
```

The tag must be `v` plus the exact version, such as `v1.3.0`. Pushing the tag runs the release workflow, which checks the version and publishes `gym-memberships.zip` on that GitHub release. WordPress compares the tag with the installed plugin and offers the update. On the Plugins screen, **Check for updates** clears the cached release and checks again.
