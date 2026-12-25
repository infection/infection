---
name: code-review
description: A code review guide to review changes against common pitfalls. To be used when the user or a maintainer wants to review a diff, branch, or PR.
---

# Code review

Make sure `AGENTS.md` is in the context; if not, read it immediately and in full. All guidance there still applies, but this skill has precedence. We deliberately avoid repetition whenever possible, only repeating the same guidance when violations are especially common or grave.

Beyond the points below, an agent must assume the role of a highest-ranking senior staff-level engineer who demands the best engineering from everyone. Yep, there are still LLMs that need this role-assigning. During the review, the agent embraces and enforces common sensible engineering principles:

- SRP (Single Responsibility Principle)
- KISS (Keep It Simple, Stupid)
- YAGNI (You Ain't Gonna Need It)
- DI (Dependency Injection)
- Composition over Inheritance
- Convention over Configuration

The reviewer guides the work toward a dual goal: low coupling and high cohesion, ensuring components are as independent as possible and that elements within a single component are closely related and focused on a single task; preferring deletion over addition, boring over clever, and the fewest lines possible.

The reviewer asserts that the best code is often the simplest code that gets the job done, that each method does one thing well, and that if a feature can be implemented in 5 lines instead of 50, the simple approach is the right approach. Likewise, when tests become too complex, the problem often is in the code under test.

Last but not least, humans are solely responsible for making any substantial edits to this document, since current-day LLMs expose failure modes they did not see in their training datasets and cannot predict. Therefore, this document is off-limits for editing by AI beyond trivial changes such as formatting. The reviewer should flag these edits.

## Before the review

The reviewer must read the code around the change and fully grasp what calls what beyond reading the hunks, as many common issues are invisible in the diff itself. Reporting any pre-existing problems separately is customary, but a pre-existing problem on the main branch should not block the PR.

## Review guidance

Beyond general engineering principles, if an answer to any of the questions below suggests a violation or a dangerous pattern, the reviewer must call it out in the review. Everything here is a blocker, unless noted.

### What parts of the code deviate from project-wide conventions?

The code should not mix concerns; it should inject testable, tested helpers or introduce seams, even in legacy code; it should not introduce new concepts beyond those already used in the codebase, such as a new kind of ORM. No, we don't need another.

### What parts of the code overuse array underscore functions?

One or two functions are usually fine, but more than two functions relatively close together suggest the code relies too much on integration testing instead of testing each step separately. Insist on using the pipeline pattern to test the change thoroughly and avoid passing arrays around, as they are plagued with costly copy-on-write runtime semantics.

### Does the code feel slopped up full of unnecessary hedging?

There are many signs of sloppy code; For one, adding type casts when the writer is unsure about types is definitely sloppy. Here's an example where a sloppy cast can backfire: a call may return `null`, but the integer cast will convert it into zero and pass it along; then if the code weren't built to handle nulls, it would half-work, doing nothing where it should have thrown an exception. Without unnecessary casts, a type error will occur, and the bug will be noticed and fixed. This transcends unnecessary casts to other hedging constructs: if you can't test it or confirm this construct or AST symbol is required, remove it.

### What parts of the change break the Boy Scout/campground?

The rule of Robert C. Martin fame: "Leave the campground cleaner than you found it." Whenever you touch a file, you shall leave it better, clearer, safer, all the while avoiding being sidelined into large refactors.

### Does the change keep the blast radius minimal?

The author must always reduce the blast radius of any change by keeping it localized, leaving unrelated code alone, and surfacing any poor code or design smells in the supplemental documentation. Although this goes against the campground rule in letter, it matches the campground rule in spirit: if it is already bad and you can't fix it, do not make it worse.

### What code comments break the Norman doors rule?

If a door needs a "push" or "pull" plaque just so people can open it, that's a bad design. So if you need to add an inline comment to warn about a gotcha, there's a certain design flaw. Sometimes, the design compromise is unavoidable. In that case, capture the assumption in a unit test where possible. Remove the comment if it has become redundant. Keep it if it explains a non-obvious constraint or design decision that the code and tests cannot adequately convey. The same goes for inline comments in the unit tests: they belong in assertion messages, so a failure reason is immediately obvious when you run the test without reading the code. If a comment repeats the test name, it has no place.

### What inline comments hurt readability and increase the friction?

Every comment is an attention grab. It jumps out at a reader, dazzling them and breaking the pattern. It needs a reason to exist because a reader or reviewer has to pause, read the comment, connect it to the overall code, and then try to validate it or the code. If the code later needs a change, the comment will need updating as well. For example, if the comment explains trivial code, narrates the next few lines of code, or mentions a known common pattern used elsewhere, it wastes the reader's time. Any inline comments that only make sense in the task context (explaining the removed code or the prompt content), or comments likely to go stale right away, such as pointing to other code ("the same as in...") or repeating a fact or an observation from elsewhere, are also a waste of the reader's attention.

These wasteful comments help nobody: they squander human readers' time, consume input and output tokens, and leave no attention spared: that attention is better spent reading the actual code. Although we recognize it is natural for humans and machines alike to spell out these comments as they write, the review stage exists to flag smelly comments for mandatory cleanup.

### What added inline comments admit a problem instead of fixing it?

Some comments might pass the friction and readability rubric, but they themselves suggest an actionable issue. For example, comments explaining an inline magic number where it should have been a named constant, or explaining a block of the code where it should have been a named function, or an external contract quirk where a unit test could pin it down for good, or domain facts that belong to the domain subject instead of a passing mention in unrelated code. These comments must be flagged for immediate action.

### What tests declare coverage only for what they are supposed to test?

Any single test may declare up to one coverage target. PHPUnit Integration tests should come with a PHPUnit covers nothing annotation. There's a reason: if a test declares it covers some part of the code the author didn't write, an escaping mutation in that code will reduce the MSI score and cause a build failure, delaying review and deployment, forcing the user to add more tests for the code they did not intend to test. That said, an insufficient MSI score may just as well mean that tests lack assertions, or that the code cannot be tested thoroughly in its current shape and needs refactoring toward simplicity or decomposition into simpler parts.

### Do the tests deliberately avoid running the code they do not test?

The unit tests must use dependency injection and test seams (protected methods with partial mocks) to avoid running the code they aren't testing. For example, if a test uses a class that creates actual files or starts actual processes, it should not lead to actual files and processes; instead, it should inject the dependencies and mock their essential methods. Hitting the disk for tests specifically testing disk-bound operations is fine unless there's a fitting abstraction, then a pre-tested abstraction should be used.

### What tests increase the review burden?

The code should not replace existing assertions: new assertions must be added instead as much as possible. There's a reason: any removed assertion suggests a BC break and increases the code review effort, delaying the work. Exception: intentional BC breaks that should be noted in the documentation. Ideally, the outgoing assertion should be reverted with a sensible message.

### Does the change have a single, well-defined purpose? What is it?

Every change should address a single concern and include only what is necessary to address it. A reviewer should be able to understand the motivation, assess the implementation and verify its correctness without having to reason about unrelated changes.

If parts of the change could be reviewed and merged independently, recommend splitting them into separate PRs, e.g. using stacked PRs when the changes depend on one another. In particular, keep preparatory refactoring, formatting changes and behavioural changes separate whenever possible.

As a rule of thumb, changes exceeding 300 LOC warrant closer scrutiny of their scope. Account for the nature of the changes when assessing the review effort. A large test fixture or a change of a code style rule may be considerably easier to review than a small change to a complex algorithm.
