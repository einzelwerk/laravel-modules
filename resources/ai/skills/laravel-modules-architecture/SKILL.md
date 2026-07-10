---
name: laravel-modules-architecture
description: Organize application code inside a module that uses ewk/laravel-modules. Use when choosing module code locations, using make:use-case/action/query/dto/vo or native make:* --module generators, and applying the package's optional layered house style without overriding host-project conventions.
---

# Module Code and Generators

Separate package guarantees from application design. The package guarantees
module-aware generator destinations and loader conventions; it does not require
every host application to use a particular domain architecture. Follow the
host repository's architecture and coding rules first.

## Use package generators

Architectural generators create `final readonly` classes in the package's house
style:

```bash
php artisan make:use-case PublishPost --module=blog  # Application/UseCases/PublishPostUseCase.php
php artisan make:action SendDigest --module=blog     # Application/Actions/SendDigestAction.php
php artisan make:query LatestPosts --module=blog     # Application/Queries/LatestPostsQuery.php
php artisan make:dto CreatePost --module=blog        # Application/DTOs/CreatePostDto.php
php artisan make:vo Money --module=blog              # Domain/VO/Money.php
```

Without `--module`, they target `app/Application/...` or `app/Domain/VO` in the
host. `UseCase`, `Action`, `Query`, and `Dto` suffixes are appended once;
`make:vo` preserves the supplied name. Generated UseCases, Actions, and Queries
expose `execute()`.

Supported native Laravel generators also accept `--module`:

```bash
php artisan make:model Post --module=blog -mfs
php artisan make:controller PostController --module=blog --requests
php artisan make:mail Digest --module=blog --markdown=mail.digest
php artisan make:test CreatePostTest --module=blog --phpunit
```

The option resolves module names case-insensitively and fails before writing for
an unknown module. Sub-generators inherit `--module`. `make:test --module` writes
feature and unit tests to the module's `Tests/` tree; the host test runner must
include those directories in its test suites.

## Apply the optional layered style

When the host has no stronger convention, use this dependency direction:

```text
Http -> Application -> Domain
```

- Put transport mapping in `Http`.
- Use a UseCase to coordinate an application operation.
- Use an Action for a focused reusable step and a Query for a read operation.
- Keep DTOs and VOs free of I/O and service dependencies.
- Prefer constructor injection so application operations remain testable.
- Keep framework request/response objects at the transport boundary when practical.

This is recommended house style, not a loader requirement. Controllers may be
invokable or conventional according to the host application. Host rules also
decide whether facades, helpers, exceptions, and additional layers are allowed.

## Respect runtime boundaries

- Read module settings through injected `FeatureRepositoryInterface`; use
  `laravel-modules-feature-toggles` for its runtime semantics.
- Place artifacts that loaders must discover in their documented conventional
  paths; application-only code may use any host-approved layout.
- Do not invent manifest flags for code placement. Loader applicability comes
  from filesystem conventions.
