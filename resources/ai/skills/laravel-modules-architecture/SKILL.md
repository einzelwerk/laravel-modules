---
name: laravel-modules-architecture
description: Use when writing application code inside a module of a Laravel app that uses ewk/laravel-modules — layering Domain/Application/Http, designing UseCases and Actions, generating classes with make:use-case/action/query/dto/vo, and keeping HTTP out of the Application layer.
---

# Module Architecture

Code inside a module follows a layered layout. Dependencies point inward:

```text
Http (controllers, requests, middleware)
  └─> Application (UseCases, Actions, Queries, DTOs)
        └─> Domain (Models, VO, Events, Listeners, Observers, Policies)
```

- **Domain** holds models and value objects. It depends on nothing above it.
- **Application** orchestrates operations. A **UseCase** is the orchestrator: it receives scalars/DTOs, coordinates domain objects and services, and returns a DTO or domain object. An **Action** is a smaller single-step operation; a **Query** is a read-only fetch.
- **Http** maps transport to the Application layer and back. Controllers are thin invokable single-action classes.

## HTTP never leaks into Application

UseCases, Actions, and Queries must not depend on `Illuminate\Http\Request`, `Response`, or any HTTP type. The controller is invokable: dependencies (the UseCase, redirector/view factory) come through the constructor, the request — and only the request — through `__invoke()`. It maps request input into a DTO or scalar arguments, calls the UseCase, and renders the result without global helpers:

```php
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;

final class PublishPostController
{
    public function __construct(
        private readonly PublishPostUseCase $useCase,
        private readonly Redirector $redirector,
    ) {}

    public function __invoke(StorePostRequest $request): RedirectResponse
    {
        $result = $this->useCase->execute(new PublishPostDto(
            title: $request->string('title')->value(),
            body: $request->string('body')->value(),
        ));

        return $this->redirector->route('posts.show', $result->postId);
    }
}
```

No business logic in controllers: validation lives in form requests, decisions live in the UseCase.

## Generators

Architectural generators create `final readonly` classes in house style. Without `--module` they target the host app (`app/Application/...`, `app/Domain/VO`); with `--module` they target the module's layer:

```bash
php artisan make:use-case PublishPost --module=blog   # Application/UseCases/PublishPostUseCase.php
php artisan make:action SendDigest --module=blog      # Application/Actions/SendDigestAction.php
php artisan make:query LatestPosts --module=blog      # Application/Queries/LatestPostsQuery.php
php artisan make:dto CreatePost --module=blog         # Application/DTOs/CreatePostDto.php
php artisan make:vo Money --module=blog               # Domain/VO/Money.php
```

Suffix rules: `UseCase`, `Action`, `Query`, `Dto` are appended automatically (and never duplicated); `make:vo` keeps the name as-is — value objects carry no suffix. Generated UseCases, Actions, and Queries expose `execute()`; `__invoke()` is reserved for controllers.

Native Laravel generators also accept `--module` (`make:model Post --module=blog -mfs`, `make:controller`, `make:request`, and 22 commands total) and place files into the module's conventional directories.

## An idiomatic UseCase

`final readonly`, constructor DI, typed exceptions, no facades or global helpers:

```php
<?php

declare(strict_types=1);

namespace App\Modules\Blog\Application\UseCases;

use App\Modules\Blog\Application\DTOs\PublishPostDto;
use App\Modules\Blog\Application\DTOs\PublishPostResult;
use App\Modules\Blog\Domain\Models\Post;
use App\Modules\Blog\Exceptions\PostAlreadyPublishedException;
use Ewk\LaravelModules\Contracts\FeatureRepositoryInterface;

final readonly class PublishPostUseCase
{
    public function __construct(
        private FeatureRepositoryInterface $features,
    ) {}

    public function execute(PublishPostDto $dto): PublishPostResult
    {
        $post = Post::query()->findOrFail($dto->postId);

        if ($post->isPublished()) {
            throw PostAlreadyPublishedException::forPost($post->id);
        }

        $post->publish(moderated: $this->features->getBool('blog', 'enable_moderation'));

        return new PublishPostResult(postId: $post->id, publishedAt: $post->published_at);
    }
}
```

Feature toggles are read through the injected `FeatureRepositoryInterface` — see the `laravel-modules-feature-toggles` skill.

## An idiomatic Action

One focused step, reusable from UseCases or queued jobs:

```php
final readonly class SendDigestAction
{
    public function __construct(
        private Mailer $mailer,
    ) {}

    public function execute(Post $post): void
    {
        $this->mailer->to($post->author->email)->send(new DigestMail($post));
    }
}
```

## DTOs and VOs are pure data

```php
final readonly class PublishPostDto
{
    public function __construct(
        public int $postId,
        public bool $notifySubscribers = false,
    ) {}
}
```

No service dependencies, no side effects, no behavior beyond simple derived accessors. If a data carrier seems to need cleanup or I/O, that responsibility belongs to the service that created it.

## Pitfalls

- No global helpers (`config()`, `app()`, `redirect()`, `view()`) — inject typed dependencies through the constructor. Prefer DI over facades everywhere; pragmatic facades like `DB::` or `Cache::` are tolerable, but never as a substitute for an injectable dependency.
- No business logic in controllers, and no `Request`/`Response` types below the Http layer. Controllers are invokable; `__invoke()` takes the request and nothing else.
- Don't pass boolean flags that switch a method's behavior — use separate methods, an enum, or a DTO field with a name that states intent.
- Throw typed, module-specific exceptions instead of generic `\RuntimeException`; let the Http layer translate them.
- `declare(strict_types=1);` in every file; concrete classes `final`, stateless services `readonly`.
