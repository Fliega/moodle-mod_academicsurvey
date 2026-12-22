import {useBuilder} from './context';
import {distinctProblems} from './problems';

/** Problems with an entry of a list. */
export function EntryProblems({path}: {path: string}) {
    const {problems} = useBuilder();
    return distinctProblems(problems.filter(problem => problem.path.startsWith(`${path}.`))).map((problem, i) => (
        <div key={i} className="as:text-sm as:text-danger">{problem.text}</div>
    ));
}
