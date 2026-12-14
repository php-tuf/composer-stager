# Translation system

The translation system provides UI string translation for Internationalization (i18n) and Localization (l10n) functionality in client applications. Any string that is intended to be used or viewed by end users is considered a UI string, including exception messages when possible.

## Overview

At the highest level, the translation system is fairly straightforward. A requesting object asks for a translatable message from itself or another object, which returns it. The requesting object sends the message a translator, which it uses to provide a translated primitive string.

```mermaid
flowchart LR
    Requester["Requester<br>requests translatables"]
    Provider["Provider<br>provides translatables"]
    Message[TranslatableMessage]
    Translator

    Requester --> Provider
    Provider -.-> Message
    Requester --> Translator
    Translator --> Message
    Message -.->|translated string| Requester
```

Exceptions hold translatable messages and provide access to them or, in case of failure, their untranslated string forms.

```mermaid
classDiagram
    class Exception
    class TranslatableMessage
    Exception *-- TranslatableMessage
```

## Detail

Here is a view of the complete system machinery:

```mermaid
classDiagram
    direction LR

    class Requester {
        -Translator
    }

    class Provider {
        <<TranslatableAwareTrait>>
        -TranslatableFactory
        #t() TranslatableMessage
        #p() TranslationParameters
        #d() DomainOptions
    }

    class TranslatableFactory {
        <<interface>>
        -DomainOptions
        -Translator
        +createTranslatableMessage()
        +createTranslationParameters()
        +createDomainOptions()
    }

    class TranslatableMessage {
        <<interface>>
        -string message
        -TranslationParameters
        +trans() string
        +__toString()
    }

    class TranslationParameters {
        <<interface>>
        -array parameters
        +getAll() array
    }

    class Translator {
        <<interface>>
        -DomainOptions
        -LocaleOptions
        +trans() string
        +getLocale() string
    }

    class DomainOptions {
        <<interface>>
        +default() string
        +exceptions() string
    }

    class LocaleOptions {
        <<interface>>
    }

    class Exception {
        <<TranslatableExceptionTrait>>
        -TranslatableMessage
        +getMessage() string
        +getTranslatableMessage()
    }

    Requester --> Provider
    Provider *-- TranslatableFactory
    TranslatableFactory *-- DomainOptions
    TranslatableFactory --> TranslationParameters
    TranslatableFactory --> TranslatableMessage : creates
    TranslatableMessage *-- TranslationParameters
    Requester *-- Translator
    Translator --> TranslatableMessage
    Translator *-- DomainOptions
    Translator *-- LocaleOptions
    Exception *-- TranslatableMessage
```

Here is the exact sequence of interactions:

```mermaid
sequenceDiagram
    participant Requester
    participant Provider
    participant TranslatableFactory
    participant TranslationParameters
    participant DomainOptions
    participant TranslatableMessage
    participant Translator

    Requester->>Provider: request message
    Provider->>TranslatableFactory: request parameters
    TranslatableFactory->>TranslationParameters: create parameters
    TranslationParameters-->>Provider: 
    Provider->>TranslatableFactory: request domain options
    TranslatableFactory->>DomainOptions: create domain options
    DomainOptions-->>Provider: 
    Provider->>TranslatableFactory: request message
    TranslatableFactory->>TranslatableMessage: create message
    TranslatableMessage-->>Requester: return message
    Requester->>Translator: get translator
    Translator-->>Requester: 
    Requester->>TranslatableMessage: request string translation (send translator)
    TranslatableMessage-->>Requester: 
```
