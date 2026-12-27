Live has no special recovery for a literal U+FFFD. While the renderer escapes the text, the token delimiter passes through U+FFFD, so an authored U+FFFD comes out as a delimiter too. The renderer then replaces every match of `delimiter digits* delimiter`, from left to right:

| Stream (`¦` is a delimiter) | Result | Pinned by |
| --- | --- | --- |
| `¦` before `¦7¦` | the first two form an empty pair, `7` becomes text, the last one has no partner and is dropped | refcorr407-mq076, refcorr65, refcorr95 |
| `¦¦` before `¦7¦` | the empty pair is consumed, token 7 renders | refcorr117 |
| `¦1` before `¦7¦` | token 1 renders, `7` becomes text | refcorr407-mq107, refcorr66, refcorr70 |
| `¦1¦` | token 1 renders | refcorr126 (`208-ufffd-bracket`) |
| `¦999¦`, no such token | `999` | refcorr396 |

This one rule replaces the walk that tracked where each delimiter came from, together with its later additions (index runs, REFCORR66, REFCORR95, REFCORR126, REFCORR396). It reproduces every capture whose source contains U+FFFD.

**Open question of REFCORR396.** That round found that `�999�` prints `999` after a line of blanks and `9995` after an empty line, and could not say why. The second value was never live output. It is the refcorr126 control `208-ctrl-ufffd-unknown`, which carries the slug `w39-s2-05`. That page held the source of `208-ufffd-bracket` (issue #208), and the control was filled in from the reference. The only capture of the shape, `wpr-bh-mq261226-63`, prints `999`, as the rule above predicts. The control is superseded in `superseded_overrides.json`, and the marker that REFCORR396 put into the source is gone.

The cases are the saved pages `wpr-bh-mq261226-76` and `wpr-bh-mq261226-107`. No live access was used in this round.
