import { short } from './texts';
import { useExtensionTranslation } from './spoken';

type Values = Record<string, string | number>;

/** Names and sizes in Latin letters stay in one piece inside a sentence that runs from right to left, and the sentence keeps its direction anywhere. */
const aside = (say: (key: string, values?: Values) => string, key: string, values?: Values): string => {
    if (!values || !Object.values(values).some((one) => typeof one === 'string')) return say(key, values);
    return `\u2067${say(key, Object.fromEntries(Object.entries(values).map(([name, one]) => [name, typeof one === 'string' && one ? `\u2068${one}\u2069` : one])))}\u2069`;
};

/** What stands between the things of a list. */
const commas: Record<string, string> = { ar: '، ', 'zh-Hans': '、' };

/** The words of resources/lang/<language>/ui.php, from the build. Text for people never stands in the code. Nothing is said until they are here. */
export function useWords() {
    const { t: say, locale, ready } = useExtensionTranslation('ui');
    const language = short(locale);
    const rtl = language === 'ar';
    return { silent: !ready, locale, comma: commas[language] ?? ', ', dir: rtl ? ('rtl' as const) : ('ltr' as const), t: rtl ? (key: string, values?: Values) => aside(say, key, values) : (key: string, values?: Values) => say(key, values) };
}
