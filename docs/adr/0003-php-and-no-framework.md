# ADR 3: PHP 8.3, and no framework

Status: accepted, March 2026.

## Context

Twelve developers who write PHP. A monolith in PHP. A twelve-month plan that
needs weekly releases, a new feature, and a partner API, all delivered by the
same twelve people while the shop keeps trading.

Rewriting in Go or Rust was costed. It produces smaller images, faster
responses and a compiler that catches a class of mistake this design would
otherwise meet at runtime.

## Decision

PHP 8.3, with `declare(strict_types=1)` everywhere, and no framework.

## Why

The constraint that decides it is not technical. A rewrite spends the first
quarter of a twelve-month plan on a language, and the plan does not have a
quarter spare. A team learning a language and a distributed architecture at
once will get the distributed architecture wrong, because that is the one with
no compiler to tell them.

No framework, because the surface this platform has is twenty-three routes,
no sessions, no templates, no forms and no object-relational mapping. What a
framework would bring that we would use is routing and a service container;
the routing is in `lib/Router.php` and is forty lines, and six services do not
need a container. What it would also bring is an upgrade path, a convention
nobody here has learned, and the habit of reaching for an abstraction when
the problem is nine lines of SQL.

## What it costs, and we accept

- **The image is 148 MB, against about 50 MB for a compiled binary.** Cloud Run
  bills for requests and CPU, not image size, so this costs cold-start seconds
  rather than euro, and a minimum instance on the order service keeps checkout
  away from them.
- **Nothing is shared between requests.** A connection opened in an entry point
  is opened again on every request. Answering six health checks cost eleven
  transactions a second against Postgres until the connection was made lazy;
  under load the same property is what a pooler exists to fix.
- **No compiler to catch what the rules classes get wrong.** This is bought
  back with the unit tests: every decision in the platform is a pure function
  and is tested as a table, which is cheaper to write than types would have
  been to learn.
- **`php -S` is not a production server.** The prototype uses it; production
  uses FrankenPHP, which is one line in the Dockerfile and changes nothing
  above it. That line is not written yet, and section 6.3 says so.
