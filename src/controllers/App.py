# coding: utf-8

class App:
    #-----------------------------------------------------------------------------------------------
    #
    #   Print app logo
    #
    #-----------------------------------------------------------------------------------------------
    def print_logo(self):
        print(r'             _ _               _       ')
        print(r' _ __   __ _| (_)___  __ _  __| | ___  ')
        print(r"| '_ \ / _` | | / __|/ _` |/ _` |/ _ \ ")
        print(r'| |_) | (_| | | \__ \ (_| | (_| |  __/ ')
        print(r'| .__/ \__,_|_|_|___/\__,_|\__,_|\___| ')
        print(r'|_|                                    ')
        print('')



    #-----------------------------------------------------------------------------------------------
    #
    #   Ask a yes/no question, return True if the answer is yes
    #
    #-----------------------------------------------------------------------------------------------
    def confirm(self, question: str) -> bool:
        print(question, end='')

        try:
            answer = input()
        except EOFError:
            raise Exception('no answer received (not running in an interactive terminal?), use --quiet to answer yes automatically')

        return answer.strip().lower() == 'y'
