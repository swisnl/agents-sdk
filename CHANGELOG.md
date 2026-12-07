# Changelog

All notable changes to `agents-sdk` will be documented in this file.

## 0.21.0 - 2026-12-07

### What's Changed

* feat: add a native Responses client and a LiteLLM compat layer by @jely2002 in https://github.com/swisnl/agents-sdk/pull/61

### New Contributors

* @jely2002 made their first contribution in https://github.com/swisnl/agents-sdk/pull/61

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.20.2...0.21.0

## 0.20.2 - 2026-07-14

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.20.1...0.20.2

## 0.20.1 - 2026-06-22

### What's Changed

* build(deps): bump actions/checkout from 6 to 7 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/57
* Fixed an issues with assistant messages appearing twice at the end of the conversation context

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.20.0...0.20.1

## 0.20.0 - 2026-04-24

### Breaking changes

* Defaults to Stateless Response API instead of Stateful Response API.

### What's Changed

* build(deps): bump dependabot/fetch-metadata from 3.0.0 to 3.1.0 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/54
* Feature/add support for stateless responses by @jormeijer in https://github.com/swisnl/agents-sdk/pull/55

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.12.0...0.20.0

## 0.12.0 - 2026-04-01

### What's Changed

* Update openai-php/client version requirement by @bbrala in https://github.com/swisnl/agents-sdk/pull/53

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.11.1...0.12.0

## 0.11.1 - 2026-03-31

### What's Changed

* build(deps-dev): update swisnl/mcp-client requirement from ^0.5.1 || ^0.6 to ^0.5.1 || ^0.6 || ^0.7 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/48
* build(deps): bump dependabot/fetch-metadata from 2.5.0 to 3.0.0 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/49
* Allow `type` in `DynamicTool` to support string or array type definitions by @jormeijer in https://github.com/swisnl/agents-sdk/pull/51

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.11.0...0.11.1

## 0.11.0 - 2026-02-19

### What's Changed

* Add MCP tool alias support for agent-visible names and descriptions by @jormeijer in https://github.com/swisnl/agents-sdk/pull/47

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.10.0...0.11.0

## 0.10.0 - 2026-02-18

### What's Changed

* build(deps-dev): update swisnl/mcp-client requirement from ^0.4 to ^0.4 || ^0.5 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/42
* feat: Add support for passing along custom headers for MCP connections by @jormeijer in https://github.com/swisnl/agents-sdk/pull/45

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.9.1...0.10.0

## 0.9.1 - 2026-01-12

### What's Changed

* build(deps): bump actions/checkout from 5 to 6 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/41
* build(deps): bump dependabot/fetch-metadata from 2.4.0 to 2.5.0 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/43
* fix an issues with casting tool properties to objects without a class

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.9.0...0.9.1

## 0.9.0 - 2025-11-07

### What's Changed

* Add support for `_meta` parameter for MCP calls
* build(deps): update openai-php/client requirement from ^0.13.0 || ^0.15.0 || ^0.17.0 to ^0.13.0 || ^0.15.0 || ^0.17.0 || ^0.18.0 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/40

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.8.1...0.9.0

## 0.8.1 - 2025-10-23

### What's Changed

* Feat: Add additional ModelSettings options by @jormeijer in https://github.com/swisnl/agents-sdk/pull/39

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.8.0...0.8.1

## 0.8.0 - 2025-10-23

### What's Changed

* Feat: Add support for observing reasoning tokens by @jormeijer in https://github.com/swisnl/agents-sdk/pull/38

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.7.2...0.8.0

## 0.7.2 - 2025-10-23

### What's Changed

* Feat: Implement ToolExecutor abstraction by @jormeijer in https://github.com/swisnl/agents-sdk/pull/37

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.7.1...0.7.2

## 0.7.1 - 2025-10-23

### What's Changed

* Fix: Wait for all tool calls to roll in before executing them by @jormeijer in https://github.com/swisnl/agents-sdk/pull/36

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.7.0...0.7.1

## 0.7.0 - 2025-10-22

### What's Changed

* Feat: Add support for parallel tool calling when using Responses endpoint by @jormeijer in https://github.com/swisnl/agents-sdk/pull/34

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.6.1...0.7.0

## 0.6.1 - 2025-10-17

### What's Changed

* Propagate the variable that contains the process resource by @jormeijer in https://github.com/swisnl/agents-sdk/pull/32
* Use native schema definition for MCP tools by @jormeijer in https://github.com/swisnl/agents-sdk/pull/33

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.6.0...0.6.1

## 0.6.0 - 2025-10-16

### What's Changed

* build(deps): update openai-php/client requirement from ^0.10.3 to ^0.10.3 || ^0.13.0 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/20
* build(deps): bump stefanzweifel/git-auto-commit-action from 5 to 6 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/22
* build(deps): update openai-php/client requirement from ^0.10.3 || ^0.13.0 to ^0.10.3 || ^0.13.0 || ^0.15.0 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/24
* build(deps): bump actions/checkout from 4 to 5 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/26
* build(deps): update openai-php/client requirement from ^0.10.3 || ^0.13.0 || ^0.15.0 to ^0.10.3 || ^0.13.0 || ^0.15.0 || ^0.17.0 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/28
* build(deps): bump stefanzweifel/git-auto-commit-action from 6 to 7 by @dependabot[bot] in https://github.com/swisnl/agents-sdk/pull/29
* Feature/add responses api support by @jormeijer in https://github.com/swisnl/agents-sdk/pull/25

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.5.0...0.6.0

## 0.5.0 - 2025-05-14

### What's Changed

* build(deps): bump dependabot/fetch-metadata from 2.3.0 to 2.4.0 by @dependabot in https://github.com/swisnl/agents-sdk/pull/18
* feat: Add support for the new Streamable Http Transporter for MCP by @jormeijer in https://github.com/swisnl/agents-sdk/pull/19

### New Contributors

* @dependabot made their first contribution in https://github.com/swisnl/agents-sdk/pull/18

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.4.0...0.5.0

## 0.4.0 - 2025-04-03

### What's Changed

* Feature: Add Model Context Protocol (MCP) support by @jormeijer in https://github.com/swisnl/agents-sdk/pull/15
* Feature: Add support for array and object tool parameters by @jormeijer in https://github.com/swisnl/agents-sdk/pull/16

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.3.0...0.4.0

## 0.3.0 - 2025-04-01

### What's Changed

* refactor: Remove illuminate/support dependency by @jormeijer in https://github.com/swisnl/agents-sdk/pull/14

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.2.1...0.3.0

## 0.2.1 - 2025-03-27

### What's Changed

* build: Remove unused http-factory-guzzle dependency by @jormeijer in https://github.com/swisnl/agents-sdk/pull/11
* test: Add missing test for ConversationSerializer by @jormeijer in https://github.com/swisnl/agents-sdk/pull/12

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.2.0...0.2.1

## 0.2.0 - 2025-03-22

### What's Changed

* feat: Add ConversationSerializer that will make it easier to save and… by @jormeijer in https://github.com/swisnl/agents-sdk/pull/8

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.1.1...0.2.0

## 0.1.1 - 2025-03-22

### What's Changed

* Fix/update readme and changelog by @bbrala in https://github.com/swisnl/agents-sdk/pull/4
* Feature/lint command by @bbrala in https://github.com/swisnl/agents-sdk/pull/6
* docs: Correcting link to Joris's bio by @jormeijer in https://github.com/swisnl/agents-sdk/pull/7
* feat: Add `owner` method to `OwnableMessageInterface` by @bbrala in https://github.com/swisnl/agents-sdk/pull/5

### New Contributors

* @jormeijer made their first contribution in https://github.com/swisnl/agents-sdk/pull/7

**Full Changelog**: https://github.com/swisnl/agents-sdk/compare/0.1.0...0.1.1

## v0.1.0 - 2025-03-20

* Initial release of the agents-sdk
