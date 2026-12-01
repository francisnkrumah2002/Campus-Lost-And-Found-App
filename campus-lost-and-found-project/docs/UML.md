# UML diagrams

View these on GitHub or in VS Code with a Mermaid preview. You can also redraw them in draw.io or StarUML for the submission.

## Use case diagram
```mermaid
flowchart LR
  S(["Student"]) --> UC1("Register or sign in")
  S --> UC2("Post lost item")
  S --> UC3("Post found item")
  S --> UC4("Search and filter items")
  S --> UC5("Mark item returned")
  S --> UC6("Reset password by SMS")
  UC2 -. includes .-> UC7("Check for matches")
  UC3 -. includes .-> UC7
  UC7 --> SMS(["SMS provider"])
  UC6 --> SMS
  UC7 -. alerts .-> O(["Other student"])
  S --> UC8("Claim an item")
  UC8 --> SMS
  OW(["Item owner"]) --> UC9("Approve or reject a claim")
  AD(["Administrator"]) --> UC10("Manage claims, items and users")
  UC10 -. includes .-> UC9
```

## Activity diagram: post an item
```mermaid
flowchart TD
  A([Start]) --> B[Student fills the item form]
  B --> C{Valid?}
  C -- No --> B
  C -- Yes --> D[Save item in database]
  D --> E[Find open items of the opposite type]
  E --> F{Match found?}
  F -- No --> G[Show Item posted]
  F -- Yes --> H[Send SMS to the other owner]
  H --> I[Show match notice]
  G --> Z([End])
  I --> Z
```

## Sequence diagram: post a found item
```mermaid
sequenceDiagram
  actor U as Student
  participant B as Browser app
  participant S as PHP API
  participant D as MySQL database
  participant M as SMS provider
  U->>B: Submit found item
  B->>S: POST /api/items
  S->>S: Check session and validate
  S->>D: INSERT item
  S->>D: SELECT open lost items
  S->>S: findMatches(item, items)
  S->>M: sendSms(owner phone, message)
  M-->>S: accepted
  S->>D: INSERT sms_log
  S-->>B: 201 item and matches
  B-->>U: Show notice and updated board
```

## Class diagram
```mermaid
classDiagram
  class User { +id +name +email +phone +hash +role }
  class Session { +token +userId +expires }
  class Item { +id +userId +type +title +cat +loc +date +contact +description +done }
  class Claim { +id +itemId +userId +message +status }
  class ResetCode { +email +codeHash +expires +tries }
  class SmsLog { +id +toPhone +message +status }
  class Matcher { +isMatch(a, b) +findMatches(item, others) }
  class SmsSender { +provider +sendSms(to, message) }
  User "1" --> "*" Item : posts
  User "1" --> "*" Session : has
  User "1" --> "0..1" ResetCode : requests
  User "1" --> "*" Claim : makes
  Item "1" --> "*" Claim : receives
  SmsSender ..> SmsLog : writes
  Matcher ..> Item : compares
```

## State diagram: item
```mermaid
stateDiagram-v2
  [*] --> Open: posted
  Open --> Returned: owner marks returned
  Returned --> Open: owner reopens
  Open --> [*]: owner removes
  Returned --> [*]: owner removes
```

## State diagram: claim
```mermaid
stateDiagram-v2
  [*] --> Pending: claimant sends message
  Pending --> Approved: owner or admin approves
  Pending --> Rejected: owner or admin rejects
  Pending --> Rejected: another claim on the item is approved
  Approved --> [*]
  Rejected --> [*]
```
