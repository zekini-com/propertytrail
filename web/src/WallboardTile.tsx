import { ChangingValue, type RenderPane } from '@zekini/wallboard-react';
import { measureName, measureOfPane } from './wallboard';

function titleOf(settings: Record<string, unknown>, fallback: string): string {
    const title = settings['title'];

    return typeof title === 'string' && title !== '' ? title : fallback;
}

/**
 * How PropertyTrail draws a pane: every figure is a count, so each is one large number under its name. The
 * colours are inherited, so the same tile reads on the app's light card and on the kiosk's dark wall.
 */
export const renderTile: RenderPane = ({ pane, value }) => {
    const measure = measureOfPane(pane);
    const name = measureName(measure);
    // Plain digits: the change cue reads the number back out of the text to show how far it moved.
    const figure = typeof value?.value === 'number' ? String(value.value) : null;

    return (
        <div
            data-wallboard-tile={measure ?? ''}
            style={{
                border: '1px solid currentColor',
                borderRadius: 8,
                boxSizing: 'border-box',
                display: 'flex',
                flexDirection: 'column',
                height: '100%',
                justifyContent: 'center',
                padding: 12,
            }}
        >
            <div style={{ fontSize: '0.8em', opacity: 0.75 }}>{titleOf(pane.settings, name?.label ?? pane.name)}</div>
            <div style={{ fontSize: '2.2em', fontWeight: 700, lineHeight: 1.1 }}>
                {figure === null ? '–' : <ChangingValue value={figure} />}
            </div>
            {name === undefined ? null : <div style={{ fontSize: '0.7em', opacity: 0.6 }}>{name.unit}</div>}
        </div>
    );
};
